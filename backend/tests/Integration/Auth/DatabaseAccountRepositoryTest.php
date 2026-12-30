<?php

// Comprueba que una cuenta se lee completa de la tabla users.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Auth;

use App\Auth\Account;
use App\Auth\DatabaseAccountRepository;
use App\Auth\Role;
use App\Auth\User;
use App\Database\Connection;
use App\Tests\Support\TestDatabase;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class DatabaseAccountRepositoryTest extends TestCase
{
    private const MIGRATION = __DIR__ . '/../../../migrations/0001_create_users.sql';

    private static Connection $connection;

    public static function setUpBeforeClass(): void
    {
        self::$connection = TestDatabase::connect();
    }

    protected function setUp(): void
    {
        // También antes: una corrida interrumpida no llega a tearDown.
        self::dropTable();
        // Se usa la migración real para probar con sus columnas y tipos.
        self::$connection->execute((string) file_get_contents(self::MIGRATION));
    }

    protected function tearDown(): void
    {
        self::dropTable();
    }

    public function testReadsActiveAccount(): void
    {
        $id = self::insert('ana@example.com', 'admin', isActive: true, expiresAt: null);
        $expected = new Account(
            new User($id, 'Ana Mora', 'ana@example.com', Role::Admin, false),
            'hash',
            true,
            3,
            null,
        );

        // assertEquals compara el contenido: son objetos distintos.
        self::assertEquals($expected, self::repository()->findById($id));
        self::assertEquals($expected, self::repository()->findByEmail('ana@example.com'));
    }

    public function testReadsInactiveAccountWithTemporaryPassword(): void
    {
        $id = self::insert('ana@example.com', 'professor', isActive: false, expiresAt: '2026-12-30 18:00:00');

        $account = self::repository()->findById($id);

        self::assertNotNull($account);
        self::assertFalse($account->isActive);
        self::assertTrue($account->user->mustChangePassword);
        self::assertSame(Role::Professor, $account->user->role);
        self::assertEquals(
            new DateTimeImmutable('2026-12-30 18:00:00', new DateTimeZone('UTC')),
            $account->temporaryPasswordExpiresAt,
        );
    }

    public function testFindByEmailIgnoresCase(): void
    {
        $id = self::insert('ana@example.com', 'administration', isActive: true, expiresAt: null);

        self::assertSame($id, self::repository()->findByEmail('ANA@Example.com')?->user->id);
    }

    public function testMissingAccountIsNull(): void
    {
        self::assertNull(self::repository()->findById(1));
        self::assertNull(self::repository()->findByEmail('ana@example.com'));
    }

    /**
     * Con fecha de vencimiento, la contraseña es temporal y hay que cambiarla.
     */
    private static function insert(string $email, string $role, bool $isActive, ?string $expiresAt): int
    {
        self::$connection->execute(
            'INSERT INTO users (full_name, email, password_hash, role, is_active, must_change_password,
                temporary_password_expires_at, session_version, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                'Ana Mora', $email, 'hash', $role, $isActive, $expiresAt !== null,
                $expiresAt, 3, '2026-12-27 00:00:00', '2026-12-27 00:00:00',
            ],
        );

        return self::$connection->lastInsertId();
    }

    private static function repository(): DatabaseAccountRepository
    {
        return new DatabaseAccountRepository(self::$connection);
    }

    private static function dropTable(): void
    {
        // migrate.php pudo dejar change_log y productions. Van primero, en ese
        // orden, porque sus claves foráneas impiden borrar users.
        self::$connection->execute('DROP TABLE IF EXISTS change_log, productions, users');
    }
}
