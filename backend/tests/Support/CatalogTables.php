<?php

// Tablas units y products para las pruebas de integración de los catálogos.

declare(strict_types=1);

namespace App\Tests\Support;

use App\Database\Connection;

final class CatalogTables
{
    public const CREATED_AT = '2026-12-01 00:00:00';

    /** products va después porque apunta a units. */
    private const MIGRATIONS = [
        __DIR__ . '/../../migrations/0003_create_units.sql',
        __DIR__ . '/../../migrations/0004_create_products.sql',
    ];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Usa las migraciones reales para probar con sus columnas e índices. No
     * carga las unidades iniciales: cada prueba crea las que necesita.
     */
    public function create(): void
    {
        // Una corrida interrumpida pudo dejarlas.
        $this->drop();

        foreach (self::MIGRATIONS as $path) {
            $this->connection->execute((string) file_get_contents($path));
        }
    }

    public function drop(): void
    {
        // products va primero por su clave foránea.
        $this->connection->execute('DROP TABLE IF EXISTS products, units');
    }

    /**
     * Crea una unidad activa que acepta decimales.
     *
     * @param array<string, bool|int|string> $values Las columnas que deben ser
     *     distintas.
     */
    public function insertUnit(array $values = []): int
    {
        return $this->insert('units', [
            'name' => 'Kilogramo',
            'symbol' => 'kg',
            'allows_decimals' => true,
            'is_active' => true,
            'created_at' => self::CREATED_AT,
            'updated_at' => self::CREATED_AT,
            ...$values,
        ]);
    }

    /**
     * Crea un producto activo.
     *
     * @param array<string, bool|int|string> $values Las columnas que deben ser
     *     distintas.
     */
    public function insertProduct(int $unitId, array $values = []): int
    {
        return $this->insert('products', [
            'name' => 'Producto de ejemplo',
            'default_unit_id' => $unitId,
            'is_active' => true,
            'created_at' => self::CREATED_AT,
            'updated_at' => self::CREATED_AT,
            ...$values,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function unit(int $id): array
    {
        return $this->connection->fetchOne('SELECT * FROM units WHERE id = ?', [$id]) ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function product(int $id): array
    {
        return $this->connection->fetchOne('SELECT * FROM products WHERE id = ?', [$id]) ?? [];
    }

    /**
     * @param array<string, bool|int|string> $row
     */
    private function insert(string $table, array $row): int
    {
        $columns = implode(', ', array_keys($row));
        $marks = implode(', ', array_fill(0, count($row), '?'));

        $this->connection->execute("INSERT INTO {$table} ({$columns}) VALUES ({$marks})", array_values($row));

        return $this->connection->lastInsertId();
    }
}
