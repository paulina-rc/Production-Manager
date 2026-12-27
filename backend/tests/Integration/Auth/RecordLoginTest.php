<?php

// Comprueba qué guarda DatabaseAccountRepository::recordLogin().
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Auth;

use App\Auth\DatabaseAccountRepository;
use App\Database\Connection;
use App\Tests\Support\AuthTables;
use App\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RecordLoginTest extends TestCase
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

    /**
     * @param array<string, string> $changes Lo que cambia además de la fecha.
     */
    #[DataProvider('hashes')]
    public function testSavesOnlyDateAndNewHash(?string $newHash, array $changes): void
    {
        $id = self::$tables->insertUser();
        $otherId = self::$tables->insertUser(['email' => 'luis@example.com']);
        $before = self::$tables->user($id);
        $otherBefore = self::$tables->user($otherId);

        (new DatabaseAccountRepository(self::$connection))->recordLogin($id, self::NOW, $newHash);

        // Compara la fila completa: updated_at y session_version no cambian.
        self::assertSame(
            [...$before, 'last_login_at' => self::NOW_IN_UTC, ...$changes],
            self::$tables->user($id),
        );
        self::assertSame($otherBefore, self::$tables->user($otherId));
    }

    /**
     * @return array<string, array{string|null, array<string, string>}>
     */
    public static function hashes(): array
    {
        return [
            'same hash' => [null, []],
            'new hash' => ['hash nuevo', ['password_hash' => 'hash nuevo']],
        ];
    }
}
