<?php

// Arma la lista de cambios que guarda el historial de una producción.

declare(strict_types=1);

namespace App\Productions;

/**
 * El formato está en docs/modelo-de-datos.md, en change_log.
 */
final class ProductionChanges
{
    /**
     * @param Production|null $before null al registrar: van todos los campos.
     * @return list<array{
     *     field: string,
     *     from: array{id: int, name: string}|string|null,
     *     to: array{id: int, name: string}|string
     * }>
     */
    public static function between(?Production $before, Production $after): array
    {
        $old = $before === null ? [] : self::fields($before);
        $changes = [];

        foreach (self::fields($after) as $field => $to) {
            $from = $old[$field] ?? null;

            if ($from === null || self::identity($from) !== self::identity($to)) {
                $changes[] = ['field' => $field, 'from' => $from, 'to' => $to];
            }
        }

        return $changes;
    }

    /**
     * @return array<string, array{id: int, name: string}|string>
     */
    private static function fields(Production $production): array
    {
        return [
            'production_date' => $production->productionDate,
            'product' => self::reference($production->product['id'], $production->product['name']),
            'section' => self::reference($production->section['id'], $production->section['name']),
            'quantity' => $production->quantity,
            'unit' => self::reference($production->unit['id'], $production->unit['name']),
            'raw_materials' => $production->rawMaterials,
            'processed_by' => self::reference($production->processedBy['id'], $production->processedBy['full_name']),
        ];
    }

    /**
     * @return array{id: int, name: string}
     */
    private static function reference(int $id, string $name): array
    {
        return ['id' => $id, 'name' => $name];
    }

    /**
     * Lo que se compara. De un producto o una persona es el id: si solo le
     * corrigieron el nombre, la producción no cambió.
     *
     * @param array{id: int, name: string}|string $value
     */
    private static function identity(array|string $value): int|string
    {
        return is_array($value) ? $value['id'] : $value;
    }
}
