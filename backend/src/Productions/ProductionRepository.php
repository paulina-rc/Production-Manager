<?php

// Lee y guarda en la tabla productions.

declare(strict_types=1);

namespace App\Productions;

use App\Database\Connection;
use DateTimeImmutable;
use DateTimeZone;

final class ProductionRepository
{
    // El estado no se guarda: una edición en el historial es lo que lo cambia.
    private const SELECT = "SELECT productions.id, productions.production_date, productions.quantity,
            productions.raw_materials, productions.created_at, productions.updated_at,
            products.id AS product_id, products.name AS product_name,
            sections.id AS section_id, sections.name AS section_name, sections.school_year,
            units.id AS unit_id, units.name AS unit_name, units.symbol AS unit_symbol,
            units.allows_decimals AS unit_allows_decimals,
            registrar.id AS registrar_id, registrar.full_name AS registrar_name,
            processor.id AS processor_id, processor.full_name AS processor_name,
            CASE WHEN EXISTS (
                SELECT 1 FROM change_log
                WHERE change_log.production_id = productions.id AND change_log.action = 'update'
            ) THEN 'edited' ELSE 'registered' END AS status
        FROM productions
        JOIN products ON products.id = productions.product_id
        JOIN sections ON sections.id = productions.section_id
        JOIN units ON units.id = productions.unit_id
        JOIN users AS registrar ON registrar.id = productions.registered_by
        JOIN users AS processor ON processor.id = productions.processed_by";

    public function __construct(private readonly Connection $connection)
    {
    }

    public function find(int $id): ?Production
    {
        $row = $this->connection->fetchOne(self::SELECT . ' WHERE productions.id = ?', [$id]);

        return $row === null ? null : self::toProduction($row);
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
            createdAt: new DateTimeImmutable($row['created_at'], $utc),
            updatedAt: new DateTimeImmutable($row['updated_at'], $utc),
        );
    }
}
