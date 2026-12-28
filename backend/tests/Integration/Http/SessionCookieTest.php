<?php

// Comprueba el encabezado Set-Cookie y la IP que recibe la API por HTTP.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Tests\Support\AuthTables;
use App\Tests\Support\DevServer;
use App\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Usa un servidor de verdad porque en la terminal PHP no guarda los encabezados:
 * dentro de la prueba, Set-Cookie no se puede leer.
 */
final class SessionCookieTest extends TestCase
{
    private static AuthTables $tables;

    private ?DevServer $server = null;

    public static function setUpBeforeClass(): void
    {
        self::$tables = new AuthTables(TestDatabase::connect());
    }

    protected function setUp(): void
    {
        self::$tables->create();
        self::$tables->insertUser();
    }

    protected function tearDown(): void
    {
        $this->server?->stop();
        self::$tables->drop();
    }

    /**
     * @param array<string, mixed> $settings
     */
    #[DataProvider('secureSettings')]
    public function testCookieIsProtectedWhenOpenedAndExpiredWhenClosed(array $settings, bool $isSecure): void
    {
        $server = $this->start($settings);
        $flags = ['path' => '/', 'httponly' => true, 'samesite' => 'Lax', ...($isSecure ? ['secure' => true] : [])];

        $login = $this->logIn($server);
        self::assertSame(200, $login['status'], $login['body']);
        $opened = self::cookies($login);
        self::assertNotSame([], $opened);

        // PHP puede enviarla más de una vez, porque el id cambia al ingresar.
        // Todas deben ir protegidas; el navegador se queda con la última.
        foreach ($opened as $cookie) {
            self::assertNotSame('', $cookie['value']);
            // Sin expires ni max-age: dura hasta cerrar el navegador. Sin
            // domain: no viaja a otros subdominios.
            self::assertEquals($flags, $cookie['attributes']);
        }

        $header = ['Cookie' => 'pm_session=' . $opened[array_key_last($opened)]['value']];
        $current = $server->request('GET', '/api/session', $header);
        self::assertSame(200, $current['status']);

        $token = json_decode($login['body'], true)['data']['csrf_token'];
        $logout = $server->request('POST', '/api/session/logout', [...$header, 'X-CSRF-Token' => $token]);
        self::assertSame(204, $logout['status']);
        $closed = self::cookies($logout);
        self::assertCount(1, $closed);

        // El navegador solo borra la cookie si path y secure son los mismos.
        $expires = $closed[0]['attributes']['expires'] ?? '';
        self::assertLessThan(time(), strtotime((string) $expires));
        self::assertEquals(
            [...$flags, 'expires' => $expires, 'max-age' => '0'],
            $closed[0]['attributes'],
        );
        self::assertSame(401, $server->request('GET', '/api/session', $header)['status']);
    }

    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function secureSettings(): array
    {
        return [
            'default' => [[], true],
            'turned on' => [['session' => ['cookie_secure' => true]], true],
            'turned off' => [['session' => ['cookie_secure' => false]], false],
        ];
    }

    public function testExpiredTemporaryPasswordDeletesCookie(): void
    {
        $server = $this->start();
        $opened = self::cookies($this->logIn($server));
        self::assertNotSame([], $opened);
        $header = ['Cookie' => 'pm_session=' . $opened[array_key_last($opened)]['value']];

        // Vence con la sesión ya abierta.
        TestDatabase::connect()->execute(
            "UPDATE users SET must_change_password = 1, temporary_password_expires_at = '2026-12-01 00:00:00'",
        );
        $rejected = $server->request('GET', '/api/session', $header);

        self::assertSame(401, $rejected['status']);
        self::assertSame('temporary_password_expired', json_decode($rejected['body'], true)['error']['code']);
        $closed = self::cookies($rejected);
        self::assertCount(1, $closed);
        $attributes = $closed[0]['attributes'];
        self::assertSame('0', $attributes['max-age'] ?? null);
        self::assertLessThan(time(), strtotime((string) ($attributes['expires'] ?? '')));
        // El navegador solo la borra si path y secure son los de la original.
        self::assertSame('/', $attributes['path'] ?? null);
        self::assertTrue($attributes['secure'] ?? false);

        // La cookie anterior tampoco sirve si alguien la guardó.
        $reused = $server->request('GET', '/api/session', $header);
        self::assertSame(401, $reused['status']);
        self::assertSame('unauthenticated', json_decode($reused['body'], true)['error']['code']);
    }

    public function testRequestWithoutSessionReceivesNoCookie(): void
    {
        $server = $this->start();

        $health = $server->request('GET', '/api/health');
        self::assertSame(204, $health['status']);
        self::assertSame([], $health['cookies']);

        $current = $server->request('GET', '/api/session');
        self::assertSame(401, $current['status']);
        self::assertSame([], $current['cookies']);

        $failed = $this->logIn($server, 'equivocada2026');
        self::assertSame(401, $failed['status']);
        self::assertSame([], $failed['cookies']);
    }

    public function testFailureKeepsConnectedIpAndNotForwardedOne(): void
    {
        $this->logIn($this->start(), 'equivocada2026', ['X-Forwarded-For' => '198.51.100.7']);

        self::assertSame([['email' => AuthTables::EMAIL, 'ip' => '127.0.0.1']], self::$tables->failures());
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function start(array $settings = []): DevServer
    {
        return $this->server = new DevServer([...TestDatabase::settings(), ...$settings]);
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, cookies: list<string>, body: string}
     */
    private function logIn(
        DevServer $server,
        string $password = AuthTables::PASSWORD,
        array $headers = [],
    ): array {
        return $server->request(
            'POST',
            '/api/session',
            ['Content-Type' => 'application/json', ...$headers],
            json_encode(['email' => AuthTables::EMAIL, 'password' => $password], JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @param array{cookies: list<string>, ...} $response
     * @return list<array{value: string, attributes: array<string, string|true>}>
     *     Los nombres de los atributos, en minúsculas.
     */
    private static function cookies(array $response): array
    {
        $cookies = [];

        foreach ($response['cookies'] as $header) {
            $parts = array_map(trim(...), explode(';', $header));
            [$name, $value] = explode('=', array_shift($parts), 2);
            self::assertSame('pm_session', $name);
            $attributes = [];

            foreach ($parts as $part) {
                $pair = explode('=', $part, 2);
                $attributes[strtolower($pair[0])] = $pair[1] ?? true;
            }

            $cookies[] = ['value' => $value, 'attributes' => $attributes];
        }

        return $cookies;
    }
}
