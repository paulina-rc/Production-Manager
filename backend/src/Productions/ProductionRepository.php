<?php

// Lee y guarda en la tabla productions.

declare(strict_types=1);

namespace App\Productions;

use App\Database\Connection;
use DateTimeImmutable;
use DateTimeZone;

final class ProductionRepository
{
    /**
     * El estado no se guarda: sale de esta condición y de IS_EDITED. Cada una
     * está una sola vez para que el filtro y lo que se muestra no se contradigan.
     */
    private const IS_VOIDED = 'productions.voided_at IS NOT NULL';

    /**
     * Tiene al menos una edición en el historial. También se cumple en una
     * anulada que antes se editó, así que IS_VOIDED se revisa primero.
     */
    private const IS_EDITED = "EXISTS (
                SELECT 1 FROM change_log
                WHERE change_log.production_id = productions.id AND change_log.action = 'update'
            )";

    private const SELECT = 'SELECT productions.id, productions.production_date, productions.quantity,
            productions.raw_materials, productions.created_at, productions.updated_at,
            productions.voided_at, productions.void_reason,
            products.id AS product_id, products.name AS product_name,
            sections.id AS section_id, sections.name AS section_name, sections.school_year,
            units.id AS unit_id, units.name AS unit_name, units.symbol AS unit_symbol,
            units.allows_decimals AS unit_allows_decimals,
            registrar.id AS registrar_id, registrar.full_name AS registrar_name,
            processor.id AS processor_id, processor.full_name AS processor_name,
            voider.id AS voider_id, voider.full_name AS voider_name,
            CASE WHEN ' . self::IS_VOIDED . " THEN 'voided'
                WHEN " . self::IS_EDITED . " THEN 'edited'
                ELSE 'registered' END AS status
        FROM productions
        JOIN products ON products.id = productions.product_id
        JOIN sections ON sections.id = productions.section_id
        JOIN units ON units.id = productions.unit_id
        JOIN users AS registrar ON registrar.id = productions.registered_by
        JOIN users AS processor ON processor.id = productions.processed_by
        LEFT JOIN users AS voider ON voider.id = productions.voided_by";

    public function __construct(private readonly Connection $connection)
    {
    }

    public function find(int $id): ?Production
    {
        $row = $this->connection->fetchOne(self::SELECT . ' WHERE productions.id = ?', [$id]);

        return $row === null ? null : self::toProduction($row);
    }

    /**
     * Lee las columnas que se pueden editar, la unidad, quién la registró y
     * cuándo se anuló, y bloquea la producción hasta que termine la transacción.
     * No une las demás tablas porque FOR UPDATE también las bloquearía.
     *
     * @return array{
     *     production_date: string,
     *     product_id: int,
     *     section_id: int,
     *     quantity: string,
     *     unit_id: int,
     *     raw_materials: string,
     *     registered_by: int,
     *     processed_by: int,
     *     voided_at: string|null
     * }|null null si no existe.
     */
    public function lock(int $id): ?array
    {
        return $this->connection->fetchOne(
            'SELECT production_date, product_id, section_id, quantity, unit_id, raw_materials, registered_by,
                processed_by, voided_at
            FROM productions WHERE id = ? FOR UPDATE',
            [$id],
        );
    }

    /**
     * @return array{productions: list<Production>, total: int} Las producciones
     *     de la página y cuántas cumplen los filtros en total.
     */
    public function list(ProductionFilters $filters): array
    {
        [$where, $params] = self::conditions($filters);
        $total = $this->connection->fetchOne("SELECT COUNT(*) AS total FROM productions{$where}", $params)['total'];
        $offset = ($filters->page - 1) * $filters->perPage;

        // Además de ahorrar la consulta, evita mandarle a la base un número que
        // no cabe en un entero, si piden una página enorme.
        if ($offset >= $total) {
            return ['productions' => [], 'total' => $total];
        }

        // El id desempata: sin él, dos del mismo día podrían cambiar de lugar
        // entre una página y otra.
        $rows = $this->connection->fetchAll(
            self::SELECT . "{$where} ORDER BY productions.production_date DESC, productions.id DESC LIMIT ? OFFSET ?",
            [...$params, $filters->perPage, $offset],
        );

        return ['productions' => array_map(self::toProduction(...), $rows), 'total' => $total];
    }

    /**
     * @param array{
     *     production_date: string,
     *     product_id: int,
     *     section_id: int,
     *     quantity: string,
     *     raw_materials: string,
     *     processed_by: int
     * } $values Los de ProductionInput, completos.
     * @param int $unitId La unidad habitual del producto.
     * @param int $registeredBy Quien tiene la sesión.
     * @param int $now Hora actual en segundos.
     * @return int El id de la producción.
     */
    public function create(array $values, int $unitId, int $registeredBy, int $now): int
    {
        $date = gmdate('Y-m-d H:i:s', $now);
        $this->connection->execute(
            'INSERT INTO productions (production_date, product_id, section_id, quantity, unit_id, raw_materials,
                registered_by, processed_by, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $values['production_date'],
                $values['product_id'],
                $values['section_id'],
                $values['quantity'],
                $unitId,
                $values['raw_materials'],
                $registeredBy,
                $values['processed_by'],
                $date,
                $date,
            ],
        );

        return $this->connection->lastInsertId();
    }

    /**
     * Guarda solo los campos que recibe.
     *
     * @param array{
     *     production_date?: string,
     *     product_id?: int,
     *     section_id?: int,
     *     quantity?: string,
     *     unit_id?: int,
     *     raw_materials?: string,
     *     processed_by?: int
     * } $changes Al menos uno. Las claves pasan al SQL como nombres de columna:
     *     deben venir de ProductionInput, nunca directo del pedido.
     * @param int $now Hora actual en segundos.
     */
    public function update(int $id, array $changes, int $now): void
    {
        $columns = implode(', ', array_map(
            static fn (string $column): string => "{$column} = ?",
            array_keys($changes),
        ));

        $this->connection->execute(
            "UPDATE productions SET {$columns}, updated_at = ? WHERE id = ?",
            [...array_values($changes), gmdate('Y-m-d H:i:s', $now), $id],
        );
    }

    /**
     * No revisa si ya estaba anulada: eso le toca a ProductionService, con la
     * producción bloqueada.
     *
     * @param int $now Hora actual en segundos.
     */
    public function void(int $id, int $voidedBy, string $reason, int $now): void
    {
        $date = gmdate('Y-m-d H:i:s', $now);

        $this->connection->execute(
            'UPDATE productions SET voided_at = ?, voided_by = ?, void_reason = ?, updated_at = ? WHERE id = ?',
            [$date, $voidedBy, $reason, $date, $id],
        );
    }

    /**
     * @return array{string, list<int|string>} El WHERE, vacío si no hay filtros,
     *     y sus parámetros.
     */
    private static function conditions(ProductionFilters $filters): array
    {
        $conditions = [];
        $params = [];
        $comparisons = [
            'productions.production_date >= ?' => $filters->dateFrom,
            'productions.production_date <= ?' => $filters->dateTo,
            'productions.product_id = ?' => $filters->productId,
            'productions.section_id = ?' => $filters->sectionId,
        ];

        foreach ($comparisons as $condition => $value) {
            if ($value !== null) {
                $conditions[] = $condition;
                $params[] = $value;
            }
        }

        if ($filters->status !== null) {
            $conditions[] = self::statusCondition($filters->status);
        }

        if ($filters->personId !== null) {
            $conditions[] = '(productions.registered_by = ? OR productions.processed_by = ?)';
            array_push($params, $filters->personId, $filters->personId);
        }

        return [$conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions), $params];
    }

    private static function statusCondition(string $status): string
    {
        // Sin default: un estado nuevo falla hasta que se decida cómo se filtra.
        return match ($status) {
            'registered' => 'NOT (' . self::IS_VOIDED . ') AND NOT ' . self::IS_EDITED,
            'edited' => 'NOT (' . self::IS_VOIDED . ') AND ' . self::IS_EDITED,
            'voided' => self::IS_VOIDED,
        };
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function toProduction(array $row): Production
    {
        $utc = new DateTimeZone('UTC');

        return new Production(
            id: $row['id'],
            code: ProductionCode::fromId($row['id']),
            productionDate: $row['production_date'],
            product: ['id' => $row['product_id'], 'name' => $row['product_name']],
            section: [
                'id' => $row['section_id'],
                'name' => $row['section_name'],
                'school_year' => $row['school_year'],
            ],
            // Connection entrega los DECIMAL como texto, con sus dos decimales.
            quantity: $row['quantity'],
            unit: [
                'id' => $row['unit_id'],
                'name' => $row['unit_name'],
                'symbol' => $row['unit_symbol'],
                'allows_decimals' => $row['unit_allows_decimals'] === 1,
            ],
            rawMaterials: $row['raw_materials'],
            registeredBy: ['id' => $row['registrar_id'], 'full_name' => $row['registrar_name']],
            processedBy: ['id' => $row['processor_id'], 'full_name' => $row['processor_name']],
            status: $row['status'],
            voidedAt: $row['voided_at'] === null ? null : new DateTimeImmutable($row['voided_at'], $utc),
            voidedBy: $row['voider_id'] === null
                ? null
                : ['id' => $row['voider_id'], 'full_name' => $row['voider_name']],
            voidReason: $row['void_reason'],
            createdAt: new DateTimeImmutable($row['created_at'], $utc),
            updatedAt: new DateTimeImmutable($row['updated_at'], $utc),
        );
    }
}
