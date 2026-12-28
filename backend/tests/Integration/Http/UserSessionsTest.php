<?php

// Comprueba qué pasa con las sesiones abiertas de una cuenta al desactivarla,
// cambiarle el rol o darle otra contraseña temporal.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Http\Response;
use App\Tests\Support\ApiClient;
use App\Tests\Support\AuthTables;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class UserSessionsTest extends UserApiTestCase
{
    private int $adminId;
    private ApiClient $admin;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adminId = self::insertAdmin();
        $this->admin = $this->client();
        $this->token = $this->admin->logIn(self::ADMIN_EMAIL);
    }

    public function testDeactivatedAccountLosesItsSession(): void
    {
        $id = self::$tables->insertUser();
        $professor = $this->client();
        $professor->logIn();
        $sessionId = $professor->sessionId;
        self::assertSame(200, $professor->request('GET', '/api/session')->status());

        $this->update($id, ['is_active' => false]);

        self::assertUnauthenticated($professor->request('GET', '/api/session'));
        self::assertNull($professor->sessionId);
        self::assertArrayNotHasKey($sessionId, $this->storage->sessions);

        // Al reactivarla, esa sesión sigue cerrada aunque alguien guardara la
        // cookie; hay que ingresar de nuevo.
        $this->update($id, ['is_active' => true]);
        $professor->sessionId = $sessionId;
        self::assertUnauthenticated($professor->request('GET', '/api/session'));
        $professor->logIn();
        self::assertSame(200, $professor->request('GET', '/api/session')->status());
    }

    /**
     * Entre los dos cambios no llega ningún pedido de la persona, así que la
     * guardia nunca ve la cuenta inactiva.
     */
    public function testReactivatingRightAwayDoesNotReviveSessions(): void
    {
        $id = self::$tables->insertUser();
        $clients = [$this->client(), $this->client()];

        foreach ($clients as $client) {
            $client->logIn();
        }

        $this->update($id, ['is_active' => false]);
        $this->update($id, ['is_active' => true]);

        foreach ($clients as $client) {
            self::assertUnauthenticated($client->request('GET', '/api/session'));
            self::assertNull($client->sessionId);
        }

        $clients[0]->logIn();
        self::assertSame(200, $clients[0]->request('GET', '/api/session')->status());
    }

    public function testEditingDataKeepsSession(): void
    {
        $id = self::$tables->insertUser();
        $client = $this->client();
        $client->logIn();
        $sessionId = $client->sessionId;

        foreach ([
            ['full_name' => 'Ana Rojas'],
            ['email' => 'rojas@example.com'],
            ['role' => 'administration'],
        ] as $changes) {
            $this->update($id, $changes);

            $response = $client->request('GET', '/api/session');
            self::assertSame(200, $response->status(), $response->body());
            self::assertSame($changes, array_intersect_key(ApiClient::json($response)['data']['user'], $changes));
            self::assertSame($sessionId, $client->sessionId);
        }
    }

    public function testNewRoleAppliesToOpenSession(): void
    {
        $id = self::$tables->insertUser();
        $client = $this->client();
        $client->logIn();
        self::assertError(403, 'forbidden', self::FORBIDDEN, $client->request('GET', '/api/users'));

        $this->update($id, ['role' => 'admin']);
        self::assertSame(200, $client->request('GET', '/api/users')->status());

        $this->update($id, ['role' => 'professor']);
        self::assertError(403, 'forbidden', self::FORBIDDEN, $client->request('GET', '/api/users'));
        // Solo pierde el permiso: la sesión sigue abierta.
        self::assertSame(200, $client->request('GET', '/api/session')->status());
    }

    public function testNewTemporaryPasswordClosesSessions(): void
    {
        $id = self::$tables->insertUser();
        $clients = [$this->client(), $this->client()];

        foreach ($clients as $client) {
            $client->logIn();
        }

        $response = $this->admin->request('POST', "/api/users/{$id}/password", token: $this->token);

        self::assertSame(200, $response->status(), $response->body());
        $data = ApiClient::json($response)['data'];
        self::assertSame(['temporary_password', 'temporary_password_expires_at'], array_keys($data));
        self::assertSame(
            self::$tables->user($id)['temporary_password_expires_at'],
            gmdate('Y-m-d H:i:s', (int) strtotime($data['temporary_password_expires_at'])),
        );

        foreach ($clients as $client) {
            self::assertUnauthenticated($client->request('GET', '/api/session'));
            self::assertNull($client->sessionId);
        }

        $client = $this->client();
        $old = ['email' => AuthTables::EMAIL, 'password' => AuthTables::PASSWORD];
        self::assertError(
            401,
            'invalid_credentials',
            'El correo o la contraseña no son correctos.',
            $client->request('POST', '/api/session', $old),
        );
        $client->logIn(password: $data['temporary_password']);
        $session = ApiClient::json($client->request('GET', '/api/session'))['data'];
        self::assertTrue($session['user']['must_change_password']);
        // La de quien la generó sigue abierta.
        self::assertSame(200, $this->admin->request('GET', '/api/users')->status());
    }

    public function testOwnTemporaryPasswordIsForbidden(): void
    {
        $before = self::allUsers();

        $response = $this->admin->request('POST', "/api/users/{$this->adminId}/password", token: $this->token);

        self::assertError(
            403,
            'forbidden',
            'No puede generar una contraseña temporal para su propia cuenta. Cámbiela desde su perfil.',
            $response,
        );
        self::assertSame($before, self::allUsers());
        self::assertSame(200, $this->admin->request('GET', '/api/users')->status());
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function update(int $id, array $changes): void
    {
        $response = $this->admin->request('PATCH', "/api/users/{$id}", $changes, $this->token);
        self::assertSame(200, $response->status(), $response->body());
    }

    private static function assertUnauthenticated(Response $response): void
    {
        self::assertError(401, 'unauthenticated', self::UNAUTHENTICATED, $response);
    }
}
