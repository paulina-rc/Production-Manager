<?php

// Lee y guarda en la tabla sections.

declare(strict_types=1);

namespace App\Catalogs;

use App\Database\Connection;
use DateTimeImmutable;
use DateTimeZone;

final class SectionRepository
{
    // Las producciones se cuentan aquí mismo para no hacer una consulta por sección.
    private const SELECT = 'SELECT id, name, school_year, is_active, created_at,
            (SELECT COUNT(*) FROM productions WHERE productions.section_id = sections.id) AS production_count
        FROM sections';

    /**
     * Primero las que empiezan con número. Se comparan como números porque, como
     * texto, 10-10 iría antes que 10-2.
     */
    private const ORDER = "ORDER BY school_year DESC,
            name NOT REGEXP '^[0-9]',
            CAST(name AS UNSIGNED),
            CAST(SUBSTRING_INDEX(name, '-', -1) AS UNSIGNED),
            name,
            id";

    public function __construct(private readonly Connection $connection)
    {
    }

    public function find(int $id): ?Section
    {
        $row = $this->connection->fetchOne(self::SELECT . ' WHERE id = ?', [$id]);

        return $row === null ? null : self::toSection($row);
    }

    /**
     * Lee la sección y la bloquea hasta que termine la transacción.
     *
     * No cuenta sus producciones: sería una lectura sin bloqueo, y la primera de
     * la transacción fija lo que ven las siguientes. No se vería lo que guardó el
     * pedido al que este esperó.
     */
    public function lock(int $id): ?Section
    {
        $row = $this->connection->fetchOne(
            'SELECT id, name, school_year, is_active, created_at FROM sections WHERE id = ? FOR UPDATE',
            [$id],
        );

        return $row === null ? null : self::toSection($row);
    }

    /**
     * @return array{sections: list<Section>, total: int} Las secciones de la
     *     página y cuántas cumplen los filtros en total.
     */
    public function list(SectionFilters $filters): array
    {
        [$where, $params] = self::conditions($filters);
        $total = $this->connection->fetchOne("SELECT COUNT(*) AS total FROM sections{$where}", $params)['total'];
        $offset = ($filters->page - 1) * $filters->perPage;

        // Además de ahorrar la consulta, evita mandarle a la base un número que
        // no cabe en un entero, si piden una página enorme.
        if ($offset >= $total) {
            return ['sections' => [], 'total' => $total];
        }

        $rows = $this->connection->fetchAll(
            self::SELECT . "{$where} " . self::ORDER . ' LIMIT ? OFFSET ?',
            [...$params, $filters->perPage, $offset],
        );

        return ['sections' => array_map(self::toSection(...), $rows), 'total' => $total];
    }

    /**
     * Cuenta también las inactivas.
     *
     * @param int|null $exceptId La sección que se edita, que puede conservar su
     *     nombre.
     */
    public function exists(string $name, int $schoolYear, ?int $exceptId = null): bool
    {
        $row = $this->connection->fetchOne(
            'SELECT id FROM sections WHERE school_year = ? AND name = ?',
            [$schoolYear, $name],
        );

        return $row !== null && $row['id'] !== $exceptId;
    }

    /**
     * @param int $now Hora actual en segundos.
     * @return int El id de la sección, que queda activa.
     */
    public function create(string $name, int $schoolYear, int $now): int
    {
        $date = gmdate('Y-m-d H:i:s', $now);
        $this->connection->execute(
            'INSERT INTO sections (name, school_year, is_active, created_at, updated_at) VALUES (?, ?, 1, ?, ?)',
            [$name, $schoolYear, $date, $date],
        );

        return $this->connection->lastInsertId();
    }

    /**
     * Guarda solo los campos que recibe.
     *
     * @param array{name?: string, is_active?: bool} $changes Al menos uno. Las
     *     claves pasan al SQL como nombres de columna: deben venir de
     *     SectionInput, nunca directo del pedido.
     * @param int $now Hora actual en segundos.
     */
    public function update(int $id, array $changes, int $now): void
    {
        $columns = implode(', ', array_map(
            static fn (string $column): string => "{$column} = ?",
            array_keys($changes),
        ));

        $this->connection->execute(
            "UPDATE sections SET {$columns}, updated_at = ? WHERE id = ?",
            [...array_values($changes), gmdate('Y-m-d H:i:s', $now), $id],
        );
    }

    /**
     * @return array{string, list<bool|int>} El WHERE, vacío si no hay filtros, y
     *     sus parámetros.
     */
    private static function conditions(SectionFilters $filters): array
    {
        $conditions = [];
        $params = [];

        if ($filters->schoolYear !== null) {
            $conditions[] = 'school_year = ?';
            $params[] = $filters->schoolYear;
        }

        if ($filters->isActive !== null) {
            $conditions[] = 'is_active = ?';
            $params[] = $filters->isActive;
        }

        return [$conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions), $params];
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function toSection(array $row): Section
    {
        return new Section(
            $row['id'],
            $row['name'],
            $row['school_year'],
            $row['is_active'] === 1,
            $row['production_count'] ?? null,
            new DateTimeImmutable($row['created_at'], new DateTimeZone('UTC')),
        );
    }
}
