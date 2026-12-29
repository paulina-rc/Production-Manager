<?php

// Comprueba que se reconozca cuál índice único rechazó un valor.

declare(strict_types=1);

namespace App\Tests\Unit\Database;

use App\Database\DuplicateKey;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DuplicateKeyTest extends TestCase
{
    private const DUPLICATE = 1062;

    #[DataProvider('messages')]
    public function testIndexName(string $detail, ?string $expected): void
    {
        self::assertSame($expected, DuplicateKey::indexName(self::error(self::DUPLICATE, $detail)));
    }

    /**
     * @return array<string, array{string, string|null}>
     */
    public static function messages(): array
    {
        return [
            'MariaDB' => ["Duplicate entry 'Kilogramo' for key 'uq_units_name'", 'uq_units_name'],
            'MySQL 8' => ["Duplicate entry 'Kilogramo' for key 'units.uq_units_name'", 'uq_units_name'],
            'value that looks like an index' => [
                "Duplicate entry 'x' for key 'uq_units_name' for key 'uq_units_symbol'",
                'uq_units_symbol',
            ],
            'value with quotes and dots' => ["Duplicate entry 'a.'b'.c' for key 'units.uq_units_symbol'", 'uq_units_symbol'],
            'value with a line break' => ["Duplicate entry 'a'\nb' for key 'uq_units_name'", 'uq_units_name'],
            'server in another language' => [
                "Entrada duplicada 'Kilogramo' para la clave 'uq_units_name'",
                'uq_units_name',
            ],
            'unknown format' => ['Duplicate entry', null],
        ];
    }

    public function testOtherErrors(): void
    {
        $detail = "Cannot add a row for key 'uq_units_name'";

        self::assertNull(DuplicateKey::indexName(self::error(1452, $detail)));
        // Sin datos del servidor, como al fallar la conexión.
        self::assertNull(DuplicateKey::indexName(new PDOException($detail)));
    }

    private static function error(int $code, string $detail): PDOException
    {
        $error = new PDOException("SQLSTATE[23000]: Integrity constraint violation: {$code} {$detail}");
        $error->errorInfo = ['23000', $code, $detail];

        return $error;
    }
}
