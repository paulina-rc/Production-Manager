<?php

// Comprueba el cambio de la contraseña propia y qué pasa con las sesiones.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Auth;

use App\Auth\AccountRepository;
use App\Auth\Csrf;
use App\Auth\DatabaseAccountRepository;
use App\Auth\PasswordChange;
use App\Auth\Session;
use App\Database\Connection;
use App\Http\ApiError;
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
final class PasswordChangeTest extends TestCase
{
    private const NEW_PASSWORD = 'otroejemplo2027';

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
     * @param array<string, mixed>|null $body
     * @param array<string, string> $fields
     */
    #[DataProvider('invalidBodies')]
    public function testInvalidDataChangesNothing(?array $body, array $fields): void
    {
        $id = self::$tables->insertUser();
        $client = $this->client();
        $token = $client->logIn();
        $sessionId = $client->sessionId;
        $before = self::$tables->user($id);

        $response = $client->request('POST', '/api/session/password', $body, $token);

        self::assertSame(422, $response->status());
        self::assertSame(
            ['error' => [
                'code' => 'validation_failed',
                'message' => 'Revise los campos marcados.',
                'fields' => $fields,
            ]],
            ApiClient::json($response),
        );
        self::assertSame($before, self::$tables->user($id));
        // La sesión sigue abierta, con el mismo id y el mismo token.
        self::assertSame($sessionId, $client->sessionId);
        self::assertSame($token, ApiClient::json($client->request('GET', '/api/session'))['data']['csrf_token']);
    }

    /**
     * @return array<string, array{array<string, mixed>|null, array<string, string>}>
     */
    public static function invalidBodies(): array
    {
        $current = ['current_password' => AuthTables::PASSWORD];
        $new = ['new_password' => self::NEW_PASSWORD];
        $noCurrent = ['current_password' => 'Escriba su contraseña actual.'];
        $noNew = ['new_password' => 'Escriba la contraseña nueva.'];
        $wrongCurrent = ['current_password' => 'La contraseña actual no es correcta.'];

        return [
            'without body' => [null, [...$noCurrent, ...$noNew]],
            'missing current' => [$new, $noCurrent],
            'missing new' => [$current, $noNew],
            'empty' => [['current_password' => '', 'new_password' => ''], [...$noCurrent, ...$noNew]],
            'not text' => [['current_password' => 1, 'new_password' => [2]], [...$noCurrent, ...$noNew]],
            'wrong current' => [['current_password' => 'equivocada2026', ...$new], $wrongCurrent],
            // Los espacios cuentan: no se recortan.
            'current with extra space' => [
                ['current_password' => AuthTables::PASSWORD . ' ', ...$new],
                $wrongCurrent,
            ],
            // Las demás reglas están en Unit/Auth/PasswordRulesTest.php.
            'weak new' => [
                [...$current, 'new_password' => 'corta1'],
                ['new_password' => 'La contraseña debe tener al menos 10 caracteres.'],
            ],
            'same as current' => [
                [...$current, 'new_password' => AuthTables::PASSWORD],
                ['new_password' => 'La contraseña nueva debe ser distinta de la actual.'],
            ],
        ];
    }

    public function testSuccessReplacesTemporaryPassword(): void
    {
        $id = self::$tables->insertUser([
            'must_change_password' => true,
            // Lejana, porque las rutas usan la hora real.
            'temporary_password_expires_at' => '2099-01-01 00:00:00',
        ]);
        $client = $this->client();
        $oldToken = $client->logIn();
        $oldId = $client->sessionId;
        $before = self::$tables->user($id);

        $response = $this->change($client, $oldToken);

        self::assertSame(200, $response->status());
        $data = ApiClient::json($response)['data'];
        self::assertSame(
            [
                'id' => $id,
                'full_name' => 'Ana Mora',
                'email' => AuthTables::EMAIL,
                'role' => 'professor',
                'must_change_password' => false,
            ],
            $data['user'],
        );
        self::assertNotSame($oldToken, $data['csrf_token']);
        self::assertNotNull($client->sessionId);
        self::assertNotSame($oldId, $client->sessionId);
        self::assertSame([$client->sessionId], array_keys($this->storage->sessions));

        $after = self::$tables->user($id);
        self::assertTrue(password_verify(self::NEW_PASSWORD, $after['password_hash']));
        self::assertGreaterThan(AuthTables::CREATED_AT, $after['updated_at']);
        self::assertSame(
            [
                ...$before,
                'password_hash' => $after['password_hash'],
                'must_change_password' => 0,
                'temporary_password_expires_at' => null,
                'session_version' => 4,
                'updated_at' => $after['updated_at'],
            ],
            $after,
        );
    }

    public function testOnlyNewTokenWorksAfterChange(): void
    {
        self::$tables->insertUser();
        $client = $this->client();
        $oldToken = $client->logIn();
        $newToken = ApiClient::json($this->change($client, $oldToken))['data']['csrf_token'];

        $rejected = $client->request('POST', '/api/session/logout', token: $oldToken);
        self::assertSame(403, $rejected->status());
        self::assertSame('csrf_invalid', ApiClient::json($rejected)['error']['code']);

        self::assertSame(204, $client->request('POST', '/api/session/logout', token: $newToken)->status());
    }

    public function testRequiresCsrfToken(): void
    {
        $id = self::$tables->insertUser();
        $client = $this->client();
        $client->logIn();
        $before = self::$tables->user($id);

        $response = $this->change($client, null);

        self::assertSame(403, $response->status());
        self::assertSame('csrf_invalid', ApiClient::json($response)['error']['code']);
        self::assertSame($before, self::$tables->user($id));
    }

    public function testChangeClosesOtherSessions(): void
    {
        self::$tables->insertUser();
        $client = $this->client();
        $other = $this->client();
        $token = $client->logIn();
        $other->logIn();
        self::assertSame(200, $other->request('GET', '/api/session')->status());

        self::assertSame(200, $this->change($client, $token)->status());

        $rejected = $other->request('GET', '/api/session');
        self::assertSame(401, $rejected->status());
        self::assertSame('unauthenticated', ApiClient::json($rejected)['error']['code']);
        self::assertNull($other->sessionId);
        self::assertSame(200, $client->request('GET', '/api/session')->status());
    }

    public function testCrossedChangeClosesSessionAndKeepsFirstPassword(): void
    {
        $id = self::$tables->insertUser();
        $real = new DatabaseAccountRepository(self::$connection);
        $account = $real->findById($id);
        self::assertNotNull($account);

        // Otra sesión guarda su cambio justo después de que esta leyó la cuenta.
        $accounts = $this->createMock(AccountRepository::class);
        $accounts->method('findById')->willReturnCallback(static function () use ($real, $id, $account) {
            self::assertTrue($real->changePassword($id, 3, 'hash del primero', time()));

            return $account;
        });
        $accounts->expects(self::once())->method('changePassword')
            ->willReturnCallback($real->changePassword(...));

        $session = new Session([], null, $this->storage);
        $session->logIn($id, 3);
        Csrf::issue($session);

        try {
            (new PasswordChange($accounts, $session))->change($account->user, [
                'current_password' => AuthTables::PASSWORD,
                'new_password' => self::NEW_PASSWORD,
            ]);
            self::fail('Se esperaba un ApiError.');
        } catch (ApiError $error) {
            self::assertSame(401, $error->status());
            self::assertSame('unauthenticated', $error->errorCode());
        }

        self::assertFalse($session->isActive());
        self::assertSame([], $this->storage->sessions);
        self::assertSame('hash del primero', self::$tables->user($id)['password_hash']);
        self::assertSame(4, self::$tables->user($id)['session_version']);
    }

    private function change(ApiClient $client, ?string $token): Response
    {
        return $client->request('POST', '/api/session/password', [
            'current_password' => AuthTables::PASSWORD,
            'new_password' => self::NEW_PASSWORD,
        ], $token);
    }

    private function client(): ApiClient
    {
        return new ApiClient(self::$connection, $this->storage);
    }
}
