<?php

// Comprueba las 72 horas de una contraseña temporal, desde que se genera hasta
// que vence, se renueva o se cambia.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Users;

use App\Auth\Access;
use App\Auth\DatabaseAccountRepository;
use App\Auth\Guard;
use App\Auth\Login;
use App\Auth\PasswordChange;
use App\Auth\RateLimiter;
use App\Auth\Session;
use App\Auth\User;
use App\Http\Request;
use App\Tests\Support\ApiClient;
use App\Tests\Support\AuthTables;
use App\Tests\Support\MemorySessionStorage;
use App\Users\IssuedPassword;
use App\Users\UserService;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Une las piezas reales con un reloj que se puede adelantar. ApiClient no sirve
 * aquí porque las rutas usan la hora real.
 *
 * El límite en la guardia, con todo tipo de rutas, está en
 * Unit/Auth/GuardTest.php; aquí se prueba con una cuenta guardada en la base.
 *
 * Cada prueba va en su propio proceso porque usa una sesión real de PHP; el
 * motivo está en Unit/Auth/SessionTest.php.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TemporaryPasswordExpiryTest extends UserServiceTestCase
{
    /** 72 horas después de NOW. */
    private const EXPIRY = self::NOW + 72 * 60 * 60;
    private const EXPIRY_TEXT = '2027-01-18 08:00:00';

    /** Cualquier id distinto del de la cuenta: el servicio solo los compara. */
    private const ACTOR_ID = 999;

    private const NEW_PASSWORD = 'otroejemplo2027';

    private int $now = self::NOW;
    private MemorySessionStorage $storage;

    /** Lo que lleva la cookie; null si el navegador no tiene una. */
    private ?string $sessionId = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = new MemorySessionStorage();
    }

    #[DataProvider('timezones')]
    public function testCreateSavesExpiryIn72Hours(string $timezone): void
    {
        date_default_timezone_set($timezone);

        self::assertExpiresIn72Hours($this->createAccount());
    }

    #[DataProvider('timezones')]
    public function testResetSavesExpiryIn72Hours(string $timezone): void
    {
        date_default_timezone_set($timezone);
        $id = self::$tables->insertUser();

        self::assertExpiresIn72Hours($this->users()->resetPassword($id, self::ACTOR_ID));
    }

    /**
     * La hora guardada va en UTC aunque PHP use otra zona.
     *
     * @return array<string, array{string}>
     */
    public static function timezones(): array
    {
        return ['UTC' => ['UTC'], 'Costa Rica' => ['America/Costa_Rica']];
    }

    public function testCanLogInUntilOneSecondBeforeExpiry(): void
    {
        $issued = $this->createAccount();
        $this->now = self::EXPIRY - 1;

        $user = $this->logIn($issued->temporaryPassword);

        self::assertSame($issued->user->id, $user->id);
        self::assertTrue($user->mustChangePassword);
    }

    #[DataProvider('expiredTimes')]
    public function testCannotLogInFromExactExpiry(int $now): void
    {
        $issued = $this->createAccount();
        $this->now = $now;

        $this->assertExpired(fn () => $this->logIn($issued->temporaryPassword));
        self::assertNull(self::$tables->user($issued->user->id)['last_login_at']);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function expiredTimes(): array
    {
        return ['exact time' => [self::EXPIRY], 'one day later' => [self::EXPIRY + 24 * 60 * 60]];
    }

    /**
     * El encabezado que borra la cookie se revisa en
     * Integration/Http/SessionCookieTest.php.
     */
    public function testOpenSessionClosesAtExactExpiry(): void
    {
        $issued = $this->createAccount();
        // Un minuto antes, para que la sesión no venza por inactividad.
        $this->now = self::EXPIRY - 60;
        $this->logIn($issued->temporaryPassword);
        $openId = $this->sessionId;

        $this->now = self::EXPIRY - 1;
        self::assertSame($issued->user->id, $this->currentUser()->id);

        $this->now = self::EXPIRY;
        $this->assertExpired(fn () => $this->currentUser());

        // El id tampoco sirve si alguien lo guardó: ya no hay una sesión que
        // pueda decir que la contraseña venció.
        $this->sessionId = $openId;
        self::assertApiError(401, 'unauthenticated', [], fn () => $this->currentUser());
    }

    public function testResetAfterExpiryStartsAnother72Hours(): void
    {
        $expired = $this->createAccount();
        $id = $expired->user->id;
        $this->now = self::EXPIRY + 24 * 60 * 60;
        $this->assertExpired(fn () => $this->logIn($expired->temporaryPassword));

        $renewed = $this->users()->resetPassword($id, self::ACTOR_ID);

        // Cuatro días después de la primera: uno pasó desde que venció.
        self::assertSame('2027-01-22 08:00:00', self::$tables->user($id)['temporary_password_expires_at']);
        self::assertApiError(
            401,
            'invalid_credentials',
            [],
            fn () => $this->logIn($expired->temporaryPassword),
        );
        self::assertSame($id, $this->logIn($renewed->temporaryPassword)->id);

        $newExpiry = $this->now + 72 * 60 * 60;
        $this->now = $newExpiry - 1;
        self::assertSame($id, $this->logIn($renewed->temporaryPassword)->id);

        $this->now = $newExpiry;
        $this->assertExpired(fn () => $this->currentUser());
        $this->assertExpired(fn () => $this->logIn($renewed->temporaryPassword));
    }

    /**
     * La ruta y lo demás que cambia están en
     * Integration/Auth/PasswordChangeTest.php.
     */
    public function testOldExpiryDoesNotMatterAfterChangingPassword(): void
    {
        $issued = $this->createAccount();
        $this->now = self::EXPIRY - 60;
        $this->logIn($issued->temporaryPassword);

        $this->changePassword($issued->temporaryPassword);

        $row = self::$tables->user($issued->user->id);
        self::assertSame(0, $row['must_change_password']);
        self::assertNull($row['temporary_password_expires_at']);

        // La sesión abierta sigue sirviendo y también se puede ingresar de nuevo.
        $this->now = self::EXPIRY;
        self::assertFalse($this->currentUser()->mustChangePassword);
        $this->sessionId = null;
        self::assertFalse($this->logIn(self::NEW_PASSWORD)->mustChangePassword);
    }

    private function createAccount(): IssuedPassword
    {
        return $this->users()->create([
            'full_name' => 'Ana Mora',
            'email' => AuthTables::EMAIL,
            'role' => 'professor',
        ]);
    }

    private function users(): UserService
    {
        return new UserService(self::$connection, $this->clock());
    }

    private function logIn(string $password): User
    {
        return $this->inRequest(function (Session $session) use ($password): User {
            $login = new Login(
                new DatabaseAccountRepository(self::$connection),
                new RateLimiter(self::$connection, [], $this->clock()),
                $session,
                $this->clock(),
            );

            return $login->attempt(['email' => AuthTables::EMAIL, 'password' => $password], ApiClient::IP);
        });
    }

    private function currentUser(): User
    {
        return $this->inRequest(fn (Session $session): User => $this->authorize($session));
    }

    private function changePassword(string $current): void
    {
        $this->inRequest(function (Session $session) use ($current): User {
            $user = $this->authorize($session);
            $change = new PasswordChange(
                new DatabaseAccountRepository(self::$connection),
                $session,
                $this->clock(),
            );

            return $change->change($user, ['current_password' => $current, 'new_password' => self::NEW_PASSWORD]);
        });
    }

    /**
     * Pasa por la guardia como GET /api/session, que se puede usar con el cambio
     * de contraseña pendiente.
     */
    private function authorize(Session $session): User
    {
        $guard = new Guard($session, new DatabaseAccountRepository(self::$connection), $this->clock());
        $user = $guard->authorize(
            Request::create('GET', '/api/session'),
            Access::authenticated()->withPendingPassword(),
        );
        self::assertNotNull($user);

        return $user;
    }

    /**
     * Hace un pedido con la cookie que tiene el navegador y recuerda la que
     * queda, igual que ApiClient.
     *
     * @param Closure(Session): User $action
     */
    private function inRequest(Closure $action): User
    {
        $_COOKIE = $this->sessionId === null ? [] : ['pm_session' => $this->sessionId];
        $_SESSION = [];
        session_id($this->sessionId ?? '');

        try {
            return $action(new Session([], $this->clock(), $this->storage));
        } finally {
            $this->sessionId = session_status() === PHP_SESSION_ACTIVE ? (string) session_id() : null;
            session_write_close();
        }
    }

    /**
     * @return Closure(): int
     */
    private function clock(): Closure
    {
        return fn (): int => $this->now;
    }

    /**
     * Rechaza el pedido y no deja ninguna sesión, ni en el navegador ni en el
     * servidor.
     *
     * @param callable(): mixed $action
     */
    private function assertExpired(callable $action): void
    {
        self::assertApiError(401, 'temporary_password_expired', [], $action);
        self::assertNull($this->sessionId);
        self::assertSame([], $this->storage->sessions);
    }

    private static function assertExpiresIn72Hours(IssuedPassword $issued): void
    {
        $row = self::$tables->user($issued->user->id);
        self::assertSame(self::EXPIRY_TEXT, $row['temporary_password_expires_at']);

        $returned = $issued->user->temporaryPasswordExpiresAt;
        self::assertNotNull($returned);
        self::assertSame(self::EXPIRY, $returned->getTimestamp());
        self::assertSame(0, $returned->getOffset());
    }
}
