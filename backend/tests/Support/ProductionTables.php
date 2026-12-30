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
    /** change_log va después porque apunta a productions. */
    private const MIGRATIONS = [
        __DIR__ . '/../../migrations/0007_create_productions.sql',
        __DIR__ . '/../../migrations/0008_create_change_log.sql',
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
}
