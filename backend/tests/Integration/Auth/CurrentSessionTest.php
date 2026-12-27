<?php

// Comprueba las rutas que devuelven el usuario actual y cierran la sesión.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Auth;

use App\Auth\Session;
use App\Database\Connection;
use App\Http\Response;
use App\Tests\Support\ApiClient;
use App\Tests\Support\AuthTables;
use App\Tests\Support\MemorySessionStorage;
use App\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Cada prueba va en su propio proceso porque usa una sesión real de PHP; el
 * motivo está en Unit/Auth/SessionTest.php.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CurrentSessionTest extends TestCase
{
    private const TEMPORARY = [
        'must_change_password' => true,
        // Lejana, porque las rutas usan la hora real.
        'temporary_password_expires_at' => '2099-01-01 00:00:00',
    ];

    private static Connection $connection;
    private static AuthTables $tables;

    private MemorySessionStorage $storage;

    public static function setUpBeforeClass(): void
    {
        self::$connection = TestDatabase::connect();
        self::$tables = new AuthTables(self::$connection);
    }

    protected function setUp(): void
    {
        self::$tables->create();
        $this->storage = new MemorySessionStorage();
    }

    protected function tearDown(): void
    {
        self::$tables->drop();
    }

    /**
     * @param array<string, bool|string> $account
     */
    #[DataProvider('accounts')]
    public function testReturnsCurrentUserAndSameToken(array $account, bool $mustChangePassword): void
    {
        $id = self::$tables->insertUser($account);
        $client = $this->client();
        $token = $client->logIn();
        $sessionId = $client->sessionId;

        $response = $client->request('GET', '/api/session');

        self::assertSame(200, $response->status());
        self::assertSame(
            ['data' => [
                'user' => [
                    'id' => $id,
                    'full_name' => 'Ana Mora',
                    'email' => AuthTables::EMAIL,
                    'role' => 'professor',
                    'must_change_password' => $mustChangePassword,
                ],
                'csrf_token' => $token,
            ]],
            ApiClient::json($response),
        );
        self::assertSame($sessionId, $client->sessionId);
    }

    /**
     * @return array<string, array{array<string, bool|string>, bool}>
     */
    public static function accounts(): array
    {
        return ['own password' => [[], false], 'pending password' => [self::TEMPORARY, true]];
    }

    public function testCurrentUserWithoutSessionIsUnauthenticated(): void
    {
        $client = $this->client();

        self::assertUnauthenticated($client->request('GET', '/api/session'));
        self::assertNull($client->sessionId);
    }

    public function testSessionWithoutTokenReceivesOne(): void
    {
        $id = self::$tables->insertUser();
        $session = new Session([], null, $this->storage);
        $session->logIn($id, 3);
        $client = $this->client();
        $client->sessionId = (string) session_id();
        session_write_close();

        $token = ApiClient::json($client->request('GET', '/api/session'))['data']['csrf_token'];

        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $token);
        // Quedó guardado: sirve en el pedido siguiente.
        self::assertSame(204, $client->request('POST', '/api/session/logout', token: $token)->status());
    }

    /**
     * El encabezado que borra la cookie se revisa en
     * Integration/Http/SessionCookieTest.php.
     *
     * @param array<string, bool|string> $account
     */
    #[DataProvider('accounts')]
    public function testLogoutClosesOnlyThisSession(array $account): void
    {
        self::$tables->insertUser($account);
        $client = $this->client();
        $other = $this->client();
        $token = $client->logIn();
        $other->logIn();
        $closedId = $client->sessionId;

        $response = $client->request('POST', '/api/session/logout', token: $token);

        self::assertSame(204, $response->status());
        self::assertSame('', $response->body());
        self::assertNull($client->sessionId);
        self::assertSame([$other->sessionId], array_keys($this->storage->sessions));

        // El id anterior tampoco sirve si alguien lo guardó.
        $client->sessionId = $closedId;
        self::assertUnauthenticated($client->request('GET', '/api/session'));
        self::assertSame(200, $other->request('GET', '/api/session')->status());
    }

    public function testLogoutWithoutTokenKeepsSession(): void
    {
        self::$tables->insertUser();
        $client = $this->client();
        $client->logIn();

        $response = $client->request('POST', '/api/session/logout');

        self::assertSame(403, $response->status());
        self::assertSame('csrf_invalid', ApiClient::json($response)['error']['code']);
        self::assertSame(200, $client->request('GET', '/api/session')->status());
    }

    public function testLogoutWithoutSessionIsUnauthenticated(): void
    {
        self::assertUnauthenticated($this->client()->request('POST', '/api/session/logout'));
    }

    private static function assertUnauthenticated(Response $response): void
    {
        self::assertSame(401, $response->status());
        self::assertSame('unauthenticated', ApiClient::json($response)['error']['code']);
    }

    private function client(): ApiClient
    {
        return new ApiClient(self::$connection, $this->storage);
    }
}
