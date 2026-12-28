<?php

// Base de las pruebas de las rutas de cuentas: tablas, clientes y errores.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Database\Connection;
use App\Http\Request;
use App\Http\Response;
use App\Tests\Support\ApiClient;
use App\Tests\Support\AuthTables;
use App\Tests\Support\MemorySessionStorage;
use App\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

/**
 * Cada clase que la use debe correr sus pruebas en procesos separados, porque
 * usan una sesión real de PHP; el motivo está en Unit/Auth/SessionTest.php.
 */
abstract class UserApiTestCase extends TestCase
{
    protected const ADMIN_EMAIL = 'admin@example.com';
    protected const MISSING_PATH = '/api/users/999';

    protected const TEMPORARY = [
        'must_change_password' => true,
        // Lejana, porque las rutas usan la hora real.
        'temporary_password_expires_at' => '2099-01-01 00:00:00',
    ];

    protected const NOT_FOUND = 'No se encontró lo que busca.';
    protected const UNAUTHENTICATED = 'Inicie sesión para continuar.';
    protected const FORBIDDEN = 'No tiene permiso para hacer esta acción.';
    protected const CHANGE_REQUIRED = 'Debe cambiar su contraseña temporal para continuar.';
    protected const INVALID_DATA = 'Revise los campos marcados.';

    protected static Connection $connection;
    protected static AuthTables $tables;

    protected MemorySessionStorage $storage;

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

    protected function client(): ApiClient
    {
        return new ApiClient(self::$connection, $this->storage);
    }

    /**
     * @param array<string, bool|int|string|null> $values
     */
    protected static function insertAdmin(array $values = []): int
    {
        return self::$tables->insertUser([
            'full_name' => 'Luisa Vega',
            'email' => self::ADMIN_EMAIL,
            'role' => 'admin',
            ...$values,
        ]);
    }

    /**
     * Un pedido con el cuerpo tal cual, para lo que ApiClient::request() no
     * puede armar.
     */
    protected static function sendBody(
        ApiClient $client,
        string $method,
        string $path,
        string $body,
        string $token,
        string $contentType = 'application/json',
    ): Response {
        $headers = ['X-CSRF-Token' => $token, 'Content-Type' => $contentType];

        return $client->send(Request::create($method, $path, [], $body, $headers, ApiClient::IP));
    }

    /**
     * Compara el cuerpo completo: fields solo puede estar si se espera.
     *
     * @param array<string, string> $fields
     */
    protected static function assertError(
        int $status,
        string $code,
        string $message,
        Response $response,
        array $fields = [],
    ): void {
        $error = ['code' => $code, 'message' => $message, ...($fields === [] ? [] : ['fields' => $fields])];

        self::assertSame(['error' => $error], ApiClient::json($response));
        self::assertSame($status, $response->status());
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected static function allUsers(): array
    {
        return self::$connection->fetchAll('SELECT * FROM users ORDER BY id');
    }
}
