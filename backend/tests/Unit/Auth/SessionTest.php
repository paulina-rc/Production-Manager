<?php

// Comprueba cómo se abre, se vence y se cierra una sesión.

declare(strict_types=1);

namespace App\Tests\Unit\Auth;

use App\Auth\Session;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SessionHandlerInterface;

/**
 * Usa las sesiones reales de PHP, con el reloj y el almacenamiento cambiados.
 *
 * Cada prueba va en su propio proceso: PHP no deja abrir una sesión después de
 * que PHPUnit escribió en pantalla, y la configuración de una pasaría a otra.
 *
 * El encabezado Set-Cookie no se revisa aquí, porque PHP no lo guarda cuando
 * corre en la terminal.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SessionTest extends TestCase
{
    private const COOKIE = 'pm_session';
    private const IDLE_SECONDS = 30 * 60;

    private int $now = 1_000_000;
    private SessionHandlerInterface $storage;

    protected function setUp(): void
    {
        $this->storage = self::memoryStorage();
    }

    public function testLogInKeepsUserAndSessionVersion(): void
    {
        $session = $this->session();
        $session->logIn(4, 2);

        self::assertTrue($session->isActive());
        self::assertSame(4, $session->userId());
        self::assertSame(2, $session->sessionVersion());
    }

    public function testNextRequestRecoversSession(): void
    {
        $this->session()->logIn(4, 2);

        $session = $this->nextRequest();

        self::assertTrue($session->isActive());
        self::assertSame(4, $session->userId());
        self::assertSame(2, $session->sessionVersion());
    }

    public function testLogInRegeneratesId(): void
    {
        $this->session()->logIn(4, 1);
        $session = $this->nextRequest();
        $oldId = session_id();
        self::assertArrayHasKey($oldId, $this->storage->sessions);

        $session->logIn(5, 1);

        self::assertNotSame($oldId, session_id());
        self::assertSame(5, $session->userId());
        self::assertArrayNotHasKey($oldId, $this->storage->sessions);
    }

    public function testIdNotCreatedByServerIsRejected(): void
    {
        $chosenId = str_repeat('a', 32);
        $_COOKIE[self::COOKIE] = $chosenId;
        $session = $this->session();
        $session->start();

        self::assertFalse($session->isActive());

        $session->logIn(4, 1);

        self::assertNotSame($chosenId, session_id());
    }

    public function testRequestWithoutCookieOpensNothing(): void
    {
        $session = $this->session();
        $session->start();

        self::assertFalse($session->isActive());
        self::assertNull($session->userId());
        self::assertNull($session->sessionVersion());
        self::assertSame(PHP_SESSION_NONE, session_status());
    }

    public function testSessionIsValidAtLimit(): void
    {
        $this->session()->logIn(4, 1);
        $this->now += self::IDLE_SECONDS;

        self::assertTrue($this->nextRequest()->isActive());
    }

    public function testSessionExpiresAfterLimit(): void
    {
        $this->session()->logIn(4, 1);
        $this->now += self::IDLE_SECONDS + 1;

        $session = $this->nextRequest();

        self::assertFalse($session->isActive());
        self::assertNull($session->userId());
        self::assertSame([], $this->storage->sessions);
    }

    public function testValidRequestRenewsLimit(): void
    {
        $this->session()->logIn(4, 1);

        $this->now += self::IDLE_SECONDS - 1;
        self::assertTrue($this->nextRequest()->isActive());

        // Desde el ingreso ya pasó el límite, pero no desde el último pedido.
        $this->now += self::IDLE_SECONDS - 1;
        self::assertTrue($this->nextRequest()->isActive());
    }

    public function testCanLogInAfterExpiring(): void
    {
        $this->session()->logIn(4, 1);
        $oldId = session_id();
        $this->now += self::IDLE_SECONDS + 1;

        $session = $this->nextRequest();
        $session->logIn(4, 1);

        self::assertTrue($session->isActive());
        self::assertNotSame($oldId, session_id());
    }

    public function testLogOutClearsEverything(): void
    {
        $this->session()->logIn(4, 1);
        $session = $this->nextRequest();

        $session->logOut();

        self::assertFalse($session->isActive());
        self::assertNull($session->userId());
        self::assertNull($session->sessionVersion());
        self::assertSame([], $_SESSION);
        self::assertSame(PHP_SESSION_NONE, session_status());
        self::assertSame([], $this->storage->sessions);
    }

    public function testCsrfTokenIsKeptBetweenRequests(): void
    {
        $session = $this->session();
        $session->logIn(4, 1);
        self::assertNull($session->csrfToken());

        $session->setCsrfToken('token');

        self::assertSame('token', $this->nextRequest()->csrfToken());
    }

    public function testLogInDropsPreviousCsrfToken(): void
    {
        $session = $this->session();
        $session->logIn(4, 1);
        $session->setCsrfToken('token');

        $session->logIn(4, 2);

        self::assertNull($session->csrfToken());
    }

    public function testLogOutDropsCsrfToken(): void
    {
        $session = $this->session();
        $session->logIn(4, 1);
        $session->setCsrfToken('token');

        $session->logOut();

        self::assertNull($session->csrfToken());
    }

    public function testCsrfTokenNeedsActiveSession(): void
    {
        $this->expectException(RuntimeException::class);

        $this->session()->setCsrfToken('token');
    }

    public function testDefaultsApplyWhenSettingsAreMissing(): void
    {
        $this->session()->logIn(4, 1);

        self::assertSame(self::COOKIE, session_name());
        self::assertSame('1', ini_get('session.use_only_cookies'));
        self::assertSame('1', ini_get('session.use_strict_mode'));

        $cookie = session_get_cookie_params();
        self::assertTrue($cookie['secure']);
        self::assertTrue($cookie['httponly']);
        self::assertSame('Lax', $cookie['samesite']);
        self::assertSame('/', $cookie['path']);
        self::assertSame(0, $cookie['lifetime']);
    }

    public function testSettingsReplaceDefaults(): void
    {
        $settings = ['cookie_name' => 'otra', 'cookie_secure' => false, 'idle_minutes' => 60];
        $this->session($settings)->logIn(4, 1);

        self::assertSame('otra', session_name());
        self::assertFalse(session_get_cookie_params()['secure']);

        $this->now += 60 * 60;
        self::assertTrue($this->nextRequest($settings)->isActive());

        $this->now += 60 * 60 + 1;
        self::assertFalse($this->nextRequest($settings)->isActive());
    }

    public function testPhpKeepsDataAtLeastForIdleTime(): void
    {
        ini_set('session.gc_maxlifetime', '60');
        $this->session()->logIn(4, 1);

        self::assertSame((string) self::IDLE_SECONDS, ini_get('session.gc_maxlifetime'));
    }

    /**
     * @param array<string, int|string> $settings
     */
    #[DataProvider('invalidSettings')]
    public function testRejectsInvalidSettings(array $settings, string $key): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("session.{$key}");

        new Session($settings);
    }

    /**
     * @return array<string, array{array<string, int|string>, string}>
     */
    public static function invalidSettings(): array
    {
        return [
            'zero minutes' => [['idle_minutes' => 0], 'idle_minutes'],
            'empty name' => [['cookie_name' => ''], 'cookie_name'],
            'name with spaces' => [['cookie_name' => 'mi sesion'], 'cookie_name'],
            'only numbers in name' => [['cookie_name' => '123'], 'cookie_name'],
        ];
    }

    /**
     * @param array<string, bool|int|string> $settings
     */
    private function session(array $settings = []): Session
    {
        return new Session($settings, fn (): int => $this->now, $this->storage);
    }

    /**
     * Termina el pedido actual y empieza otro con la misma cookie, como haría
     * el navegador.
     *
     * @param array<string, bool|int|string> $settings
     */
    private function nextRequest(array $settings = []): Session
    {
        $_COOKIE[(string) session_name()] = (string) session_id();
        session_write_close();
        $_SESSION = [];

        $session = $this->session($settings);
        $session->start();

        return $session;
    }

    /**
     * Guarda en memoria lo que PHP guardaría en archivos.
     */
    private static function memoryStorage(): SessionHandlerInterface
    {
        return new class () implements SessionHandlerInterface {
            /** @var array<string, string> */
            public array $sessions = [];

            public function open(string $path, string $name): bool
            {
                return true;
            }

            public function close(): bool
            {
                return true;
            }

            public function read(string $id): string
            {
                return $this->sessions[$id] ?? '';
            }

            public function write(string $id, string $data): bool
            {
                $this->sessions[$id] = $data;

                return true;
            }

            public function destroy(string $id): bool
            {
                unset($this->sessions[$id]);

                return true;
            }

            public function gc(int $max_lifetime): int
            {
                return 0;
            }
        };
    }
}
