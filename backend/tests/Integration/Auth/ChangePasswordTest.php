<?php

// Comprueba qué guarda DatabaseAccountRepository::changePassword() y cuándo no
// guarda nada.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Auth;

use App\Auth\DatabaseAccountRepository;
use App\Database\Connection;
use App\Tests\Support\AuthTables;
use App\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

final class ChangePasswordTest extends TestCase
{
    private const NOW = 1_800_000_000;
    private const NOW_IN_UTC = '2027-01-15 08:00:00';

    private static Connection $connection;
    private static AuthTables $tables;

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

    public function testSavesHashAndClearsTemporaryPassword(): void
    {
        $id = self::$tables->insertUser([
            'must_change_password' => true,
            'temporary_password_expires_at' => '2027-01-16 00:00:00',
        ]);
        $otherId = self::$tables->insertUser(['email' => 'luis@example.com']);
        $before = self::$tables->user($id);
        $otherBefore = self::$tables->user($otherId);

        self::assertTrue(self::repository()->changePassword($id, 3, 'hash nuevo', self::NOW));

        self::assertSame(
            [
                ...$before,
                'password_hash' => 'hash nuevo',
                'must_change_password' => 0,
                'temporary_password_expires_at' => null,
                'session_version' => 4,
                'updated_at' => self::NOW_IN_UTC,
            ],
            self::$tables->user($id),
        );
        self::assertSame($otherBefore, self::$tables->user($otherId));
    }

    public function testOutdatedSessionVersionDoesNotOverwrite(): void
    {
        $id = self::$tables->insertUser();

        // Dos cambios leyeron la versión 3; el primero en guardar gana.
        self::assertTrue(self::repository()->changePassword($id, 3, 'hash del primero', self::NOW));
        $afterFirst = self::$tables->user($id);

        self::assertFalse(self::repository()->changePassword($id, 3, 'hash del segundo', self::NOW + 1));
        self::assertSame($afterFirst, self::$tables->user($id));
    }

    private static function repository(): DatabaseAccountRepository
    {
        return new DatabaseAccountRepository(self::$connection);
    }
}
