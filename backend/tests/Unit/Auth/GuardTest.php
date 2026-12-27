<?php

// Comprueba quién puede llegar a cada ruta y en qué orden se revisa.

declare(strict_types=1);

namespace App\Tests\Unit\Auth;

use App\Auth\Access;
use App\Auth\Account;
use App\Auth\AccountRepository;
use App\Auth\Csrf;
use App\Auth\Guard;
use App\Auth\Role;
use App\Auth\Session;
use App\Auth\User;
use App\Http\ApiError;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Usa el enrutador, la sesión y el CSRF reales; solo la búsqueda de cuentas es
 * falsa.
 *
 * Cada prueba va en su propio proceso porque usa una sesión real de PHP; el
 * motivo está en SessionTest.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class GuardTest extends TestCase
{
    private const NOW = 1_800_000_000;

    private Session $session;

    /** La persona que recibió la ruta, o false si no llegó a ejecutarse. */
    private User|false|null $received = false;

    protected function setUp(): void
    {
        session_save_path(sys_get_temp_dir());
        $this->session = new Session();
    }

    protected function tearDown(): void
    {
        // Borra el archivo que PHP creó en la carpeta temporal, también si la
        // prueba terminó sin abrir la sesión.
        if (session_status() !== PHP_SESSION_ACTIVE) {
            $this->session->start();
        }

        $this->session->logOut();
    }

    public function testPublicRouteWorksWithoutSession(): void
    {
        self::assertNull($this->request('GET', Access::public()));
        self::assertNull($this->received);
    }

    public function testPublicRouteReceivesUserWithSession(): void
    {
        $account = self::account();
        $this->logIn();

        self::assertNull($this->request('GET', Access::public(), $account));
        self::assertSame($account->user, $this->received);
    }

    public function testRouteReceivesAuthenticatedUser(): void
    {
        $this->logIn();

        self::assertNull($this->request('GET', Access::authenticated(), self::account()));
        self::assertInstanceOf(User::class, $this->received);
        self::assertSame(4, $this->received->id);
        self::assertSame('Ana Mora', $this->received->fullName);
        self::assertSame('ana@example.com', $this->received->email);
        self::assertSame(Role::Professor, $this->received->role);
        self::assertFalse($this->received->mustChangePassword);
    }

    #[DataProvider('protectedRoutes')]
    public function testProtectedRouteWithoutSessionIsUnauthenticated(?Access $access): void
    {
        $this->assertRejected(401, 'unauthenticated', $this->request('GET', $access, self::account()));
    }

    /**
     * @return array<string, array{Access|null}>
     */
    public static function protectedRoutes(): array
    {
        return [
            'without declaration' => [null],
            'authenticated' => [Access::authenticated()],
            'roles' => [Access::roles(Role::Professor)],
            'pending password' => [Access::authenticated()->withPendingPassword()],
        ];
    }

    #[DataProvider('invalidAccounts')]
    public function testInvalidAccountIsUnauthenticatedAndClosesSession(?Account $account): void
    {
        $this->logIn();

        $this->assertRejected(401, 'unauthenticated', $this->request('GET', Access::authenticated(), $account));
        self::assertFalse($this->session->isActive());
        self::assertSame(PHP_SESSION_NONE, session_status());
    }

    #[DataProvider('invalidAccounts')]
    public function testInvalidAccountIsAnonymousInPublicRoute(?Account $account): void
    {
        $this->logIn();

        // Con POST y sin token: como la sesión ya se cerró, tampoco hay CSRF.
        self::assertNull($this->request('POST', Access::public(), $account));
        self::assertNull($this->received);
        self::assertFalse($this->session->isActive());
    }

    #[DataProvider('invalidAccounts')]
    public function testSessionIsCheckedBeforeCsrf(?Account $account): void
    {
        $this->logIn();

        $this->assertRejected(401, 'unauthenticated', $this->request('POST', Access::authenticated(), $account));
    }

    /**
     * @return array<string, array{Account|null}>
     */
    public static function invalidAccounts(): array
    {
        return [
            'missing' => [null],
            'inactive' => [self::account(isActive: false)],
            'other session version' => [self::account(sessionVersion: 2)],
        ];
    }

    public function testAllowedRolePasses(): void
    {
        $this->logIn();
        $access = Access::roles(Role::Admin, Role::Professor);

        self::assertNull($this->request('GET', $access, self::account(role: Role::Professor)));
        self::assertInstanceOf(User::class, $this->received);
    }

    public function testOtherRoleIsForbidden(): void
    {
        $this->logIn();
        $access = Access::roles(Role::Admin, Role::Administration);

        $this->assertRejected(403, 'forbidden', $this->request('GET', $access, self::account(role: Role::Professor)));
        // La sesión sigue siendo buena: solo le falta permiso.
        self::assertTrue($this->session->isActive());
    }

    public function testPendingPasswordIsRejected(): void
    {
        $this->logIn();
        $error = $this->request('GET', Access::authenticated(), self::account(mustChangePassword: true));

        $this->assertRejected(403, 'password_change_required', $error);
        self::assertSame('Debe cambiar su contraseña temporal para continuar.', $error->getMessage());
        self::assertTrue($this->session->isActive());
    }

    #[DataProvider('routesWithPendingPassword')]
    public function testPendingPasswordPassesWhereAllowed(Access $access): void
    {
        $this->logIn();

        self::assertNull($this->request('GET', $access, self::account(mustChangePassword: true)));
        self::assertInstanceOf(User::class, $this->received);
    }

    /**
     * @return array<string, array{Access}>
     */
    public static function routesWithPendingPassword(): array
    {
        return [
            'declared' => [Access::authenticated()->withPendingPassword()],
            'public' => [Access::public()],
        ];
    }

    public function testWithPendingPasswordKeepsRoles(): void
    {
        $this->logIn();
        $access = Access::roles(Role::Admin)->withPendingPassword();

        $this->assertRejected(403, 'forbidden', $this->request('GET', $access, self::account()));
    }

    public function testPendingPasswordIsCheckedBeforeRole(): void
    {
        $this->logIn();
        $error = $this->request('GET', Access::roles(Role::Admin), self::account(mustChangePassword: true));

        $this->assertRejected(403, 'password_change_required', $error);
    }

    public function testCsrfIsCheckedBeforePendingPasswordAndRole(): void
    {
        $this->logIn();
        $error = $this->request('POST', Access::roles(Role::Admin), self::account(mustChangePassword: true));

        $this->assertRejected(403, 'csrf_invalid', $error);
    }

    public function testPostPassesWithToken(): void
    {
        $token = $this->logIn();

        self::assertNull($this->request('POST', Access::authenticated(), self::account(), $token));
        self::assertInstanceOf(User::class, $this->received);
    }

    #[DataProvider('routesThatNeedSession')]
    public function testExpiredTemporaryPasswordClosesSession(string $method, Access $access): void
    {
        $this->logIn();
        // Con POST y sin token: esto se revisa antes que el CSRF.
        $error = $this->request($method, $access, self::temporaryAccount(self::NOW - 1));

        $this->assertRejected(401, 'temporary_password_expired', $error);
        self::assertSame(
            'Su contraseña temporal venció. Pida una nueva a un administrador.',
            $error->getMessage(),
        );
        self::assertFalse($this->session->isActive());
    }

    /**
     * @return array<string, array{string, Access}>
     */
    public static function routesThatNeedSession(): array
    {
        return [
            'authenticated' => ['GET', Access::authenticated()],
            'pending password allowed' => ['GET', Access::authenticated()->withPendingPassword()],
            'POST without token' => ['POST', Access::authenticated()->withPendingPassword()],
        ];
    }

    #[DataProvider('accountsThatHaveNotExpired')]
    public function testTemporaryPasswordThatHasNotExpiredPasses(Account $account): void
    {
        $this->logIn();

        self::assertNull($this->request('GET', Access::authenticated()->withPendingPassword(), $account));
        self::assertSame($account->user, $this->received);
        self::assertTrue($this->session->isActive());
    }

    /**
     * @return array<string, array{Account}>
     */
    public static function accountsThatHaveNotExpired(): array
    {
        return [
            'one second left' => [self::temporaryAccount(self::NOW + 1)],
            'without date' => [self::account(mustChangePassword: true)],
            // Ya la cambió: la fecha vieja no importa.
            'past date without pending change' => [
                self::account(expiresAt: new DateTimeImmutable('@' . (self::NOW - 1))),
            ],
        ];
    }

    public function testTemporaryPasswordExpiresAtExactTime(): void
    {
        $this->logIn();
        $access = Access::authenticated()->withPendingPassword();

        $this->assertRejected(
            401,
            'temporary_password_expired',
            $this->request('GET', $access, self::temporaryAccount(self::NOW)),
        );
    }

    public function testExpiredTemporaryPasswordIsAnonymousInPublicRoute(): void
    {
        $this->logIn();

        self::assertNull($this->request('POST', Access::public(), self::temporaryAccount(self::NOW - 1)));
        self::assertNull($this->received);
        self::assertFalse($this->session->isActive());
    }

    /**
     * Ingresa y termina ese pedido: el siguiente llega con la cookie, como haría
     * el navegador.
     *
     * @return string El token CSRF.
     */
    private function logIn(): string
    {
        $this->session->logIn(4, 1);
        $token = Csrf::issue($this->session);

        $_COOKIE[(string) session_name()] = (string) session_id();
        session_write_close();
        $_SESSION = [];
        $this->session = new Session();

        return $token;
    }

    /**
     * Hace un pedido a una ruta con ese acceso.
     *
     * @param Access|null $access Con null, la ruta no lo declara.
     * @param Account|null $account La cuenta 4 en la base; null si no existe.
     * @return ApiError|null El error, o null si el pedido llegó a la ruta.
     */
    private function request(
        string $method,
        ?Access $access,
        ?Account $account = null,
        ?string $token = null,
    ): ?ApiError {
        $guard = new Guard($this->session, self::repository($account), static fn (): int => self::NOW);
        $router = new Router($guard->authorize(...));
        $handler = function (Request $request, array $params, ?User $user): Response {
            $this->received = $user;

            return Response::noContent();
        };
        $router->get('/api/products', $handler, $access);
        $router->post('/api/products', $handler, $access);

        $headers = $token === null ? [] : ['X-CSRF-Token' => $token];

        try {
            $router->dispatch(Request::create($method, '/api/products', headers: $headers));
        } catch (ApiError $error) {
            return $error;
        }

        return null;
    }

    private function assertRejected(int $status, string $code, ?ApiError $error): void
    {
        self::assertNotNull($error, 'Se esperaba un ApiError.');
        self::assertSame($status, $error->status());
        self::assertSame($code, $error->errorCode());
        self::assertFalse($this->received, 'El pedido no debía llegar a la ruta.');
    }

    private static function account(
        Role $role = Role::Professor,
        bool $mustChangePassword = false,
        bool $isActive = true,
        int $sessionVersion = 1,
        ?DateTimeImmutable $expiresAt = null,
    ): Account {
        $user = new User(4, 'Ana Mora', 'ana@example.com', $role, $mustChangePassword);

        return new Account($user, 'hash', $isActive, $sessionVersion, $expiresAt);
    }

    private static function temporaryAccount(int $expiresAt): Account
    {
        return self::account(mustChangePassword: true, expiresAt: new DateTimeImmutable("@{$expiresAt}"));
    }

    private static function repository(?Account $account): AccountRepository
    {
        return new class ($account) implements AccountRepository {
            public function __construct(private readonly ?Account $account)
            {
            }

            public function findById(int $id): ?Account
            {
                return $this->account?->user->id === $id ? $this->account : null;
            }

            public function findByEmail(string $email): ?Account
            {
                return null;
            }

            public function recordLogin(int $id, int $now, ?string $newHash): void
            {
            }

            public function changePassword(int $id, int $sessionVersion, string $newHash, int $now): bool
            {
                return false;
            }

            public function createWithTemporaryPassword(
                string $fullName,
                string $email,
                Role $role,
                string $passwordHash,
                DateTimeImmutable $expiresAt,
                int $now,
            ): void {
            }

            public function recoverAccess(
                int $id,
                string $passwordHash,
                DateTimeImmutable $expiresAt,
                int $now,
            ): void {
            }
        };
    }
}
