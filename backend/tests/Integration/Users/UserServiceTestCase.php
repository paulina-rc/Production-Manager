<?php

// Base de las pruebas del servicio de cuentas: tablas, reloj y errores.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Users;

use App\Database\Connection;
use App\Http\ApiError;
use App\Tests\Support\AuthTables;
use App\Tests\Support\TestDatabase;
use App\Users\UserAccount;
use App\Users\UserService;
use PHPUnit\Framework\TestCase;

abstract class UserServiceTestCase extends TestCase
{
    /** 2027-01-15 08:00:00 UTC. */
    protected const NOW = 1_800_000_000;
    protected const NOW_TEXT = '2027-01-15 08:00:00';

    protected const EMAIL_TAKEN = ['email' => 'Ya hay una cuenta con ese correo.'];

    protected static Connection $connection;
    protected static AuthTables $tables;

    public static function setUpBeforeClass(): void
    {
        self::$connection = TestDatabase::connect();
        self::$tables = new AuthTables(self::$connection);
    }

    protected function setUp(): void
    {
        self::$tables->create();
    }

    protected function tearDown(): void
    {
        self::$tables->drop();
    }

    protected static function service(): UserService
    {
        return new UserService(self::$connection, static fn (): int => self::NOW);
    }

    /**
     * Otro pedido toma el correo justo antes de guardar. El servicio pide la
     * hora después de revisar el correo y antes de escribir: ahí entra el otro,
     * con su propia conexión.
     */
    protected static function serviceLosingEmail(string $email): UserService
    {
        return new UserService(self::$connection, static function () use ($email): int {
            (new AuthTables(TestDatabase::connect()))->insertUser(['email' => $email]);

            return self::NOW;
        });
    }

    /**
     * @param callable(): mixed $action
     * @param array<string, string> $fields
     */
    protected static function assertApiError(int $status, string $code, array $fields, callable $action): void
    {
        try {
            $action();
        } catch (ApiError $error) {
            self::assertSame($status, $error->status());
            self::assertSame($code, $error->errorCode());
            self::assertSame($fields, $error->fields());

            return;
        }

        self::fail('Se esperaba un ApiError.');
    }

    /**
     * Compara la lista completa: un campo privado agregado después también la
     * haría fallar.
     */
    protected static function assertOnlyPublicFields(UserAccount $user): void
    {
        self::assertSame(
            [
                'id', 'fullName', 'email', 'role', 'isActive', 'mustChangePassword',
                'temporaryPasswordExpiresAt', 'lastLoginAt', 'createdAt',
            ],
            array_keys(get_object_vars($user)),
        );
    }

    protected static function countUsers(): int
    {
        return self::$connection->fetchOne('SELECT COUNT(*) AS total FROM users')['total'];
    }
}
