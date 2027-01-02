<?php

// Tablas productions y change_log para las pruebas de integración de las producciones.

declare(strict_types=1);

namespace App\Tests\Support;

use App\Database\Connection;

/**
 * Apuntan a las de AuthTables y CatalogTables: se crean después que esas y se
 * borran antes.
 */
final class ProductionTables
{
    public const CREATED_AT = '2027-01-15 08:00:00';

    /** change_log va después porque apunta a productions. */
    private const MIGRATIONS = [
        __DIR__ . '/../../migrations/0007_create_productions.sql',
        __DIR__ . '/../../migrations/0008_create_change_log.sql',
        __DIR__ . '/../../migrations/0009_add_void_fields_to_productions.sql',
    ];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Usa las migraciones reales para probar con sus columnas y claves foráneas.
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
        // change_log va antes porque su clave foránea impide borrar productions.
        $this->connection->execute('DROP TABLE IF EXISTS change_log, productions');
    }

    /**
     * Crea una producción de 12.50 del viernes 15 de enero de 2027, sin
     * historial.
     *
     * @param array<string, int|string> $values product_id, section_id, unit_id,
     *     registered_by y processed_by, más las columnas que deben ser distintas.
     */
    public function insertProduction(array $values): int
    {
        return $this->insert('productions', [
            'production_date' => '2027-01-15',
            'quantity' => '12.50',
            'raw_materials' => 'Materia prima de ejemplo',
            'created_at' => self::CREATED_AT,
            'updated_at' => self::CREATED_AT,
            ...$values,
        ]);
    }

    /**
     * Agrega una fila al historial, sin cambiar la producción.
     *
     * @param string $action create, update o void.
     */
    public function insertChange(int $productionId, int $userId, string $action): int
    {
        return $this->insert('change_log', [
            'production_id' => $productionId,
            'user_id' => $userId,
            'user_name' => 'Ana Mora',
            'user_role' => 'professor',
            'action' => $action,
            'changes' => '[]',
            'created_at' => self::CREATED_AT,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function productions(): array
    {
        return $this->connection->fetchAll('SELECT * FROM productions ORDER BY id');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function changeLog(): array
    {
        return $this->connection->fetchAll('SELECT * FROM change_log ORDER BY id');
    }

    /**
     * @param array<string, int|string> $row
     */
    private function insert(string $table, array $row): int
    {
        $columns = implode(', ', array_keys($row));
        $marks = implode(', ', array_fill(0, count($row), '?'));

        $this->connection->execute("INSERT INTO {$table} ({$columns}) VALUES ({$marks})", array_values($row));

        return $this->connection->lastInsertId();
    }
}
