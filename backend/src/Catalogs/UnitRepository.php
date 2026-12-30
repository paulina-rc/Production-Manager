<?php

// Lee y guarda en la tabla units.

declare(strict_types=1);

namespace App\Catalogs;

use App\Database\Connection;
use App\Http\ListFilters;
use DateTimeImmutable;
use DateTimeZone;

final class UnitRepository
{
    // Los productos se cuentan aquí mismo para no hacer una consulta por unidad.
    private const SELECT = 'SELECT id, name, symbol, allows_decimals, is_active, created_at,
            (SELECT COUNT(*) FROM products WHERE products.default_unit_id = units.id) AS product_count
        FROM units';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function find(int $id): ?Unit
    {
        $row = $this->connection->fetchOne(self::SELECT . ' WHERE id = ?', [$id]);

        return $row === null ? null : self::toUnit($row);
    }

    /**
     * Bloquea la unidad hasta que termine la transacción y dice si está activa.
     *
     * Protocolo: quien vaya a dejar un producto activo con una unidad (al
     * crearlo, reactivarlo o cambiarle la unidad) debe llamar antes a este
     * método, en la misma transacción, y seguir solo si responde true. Quien
     * desactiva una unidad también la bloquea antes de contar sus productos. Así
     * uno de los dos espera al otro y ve lo que guardó: nunca queda un producto
     * activo con una unidad inactiva.
     *
     * @return bool|null null si no existe.
     */
    public function lockIsActive(int $id): ?bool
    {
        $row = $this->connection->fetchOne('SELECT is_active FROM units WHERE id = ? FOR UPDATE', [$id]);

        return $row === null ? null : $row['is_active'] === 1;
    }

    /**
     * Bloquea la unidad hasta que termine la transacción y dice si acepta
     * decimales.
     *
     * Protocolo: quien guarde una cantidad con decimales debe llamar antes a este
     * método, en la misma transacción, y seguir solo si responde true. Quien se
     * los quita a una unidad también la bloquea antes de buscar cantidades que
     * los lleven. Así uno de los dos espera al otro y ve lo que guardó.
     *
     * @return bool|null null si no existe.
     */
    public function lockAllowsDecimals(int $id): ?bool
    {
        $row = $this->connection->fetchOne('SELECT allows_decimals FROM units WHERE id = ? FOR UPDATE', [$id]);

        return $row === null ? null : $row['allows_decimals'] === 1;
    }

    /**
     * @return array{units: list<Unit>, total: int} Las unidades de la página y
     *     cuántas cumplen los filtros en total.
     */
    public function list(ListFilters $filters): array
    {
        $where = $filters->isActive === null ? '' : ' WHERE is_active = ?';
        $params = $filters->isActive === null ? [] : [$filters->isActive];
        $total = $this->connection->fetchOne("SELECT COUNT(*) AS total FROM units{$where}", $params)['total'];
        $offset = ($filters->page - 1) * $filters->perPage;

        // Además de ahorrar la consulta, evita mandarle a la base un número que
        // no cabe en un entero, si piden una página enorme.
        if ($offset >= $total) {
            return ['units' => [], 'total' => $total];
        }

        $rows = $this->connection->fetchAll(
            self::SELECT . "{$where} ORDER BY name, id LIMIT ? OFFSET ?",
            [...$params, $filters->perPage, $offset],
        );

        return ['units' => array_map(self::toUnit(...), $rows), 'total' => $total];
    }

    /**
     * Cuenta también las inactivas. Compara igual que el índice único: sin
     * distinguir mayúsculas ni tildes, y con la ñ como n.
     *
     * @param int|null $exceptId La unidad que se edita, que puede conservar el
     *     suyo.
     */
    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        $row = $this->connection->fetchOne('SELECT id FROM units WHERE name = ?', [$name]);

        return $row !== null && $row['id'] !== $exceptId;
    }

    /**
     * Compara igual que nameExists().
     */
    public function symbolExists(string $symbol, ?int $exceptId = null): bool
    {
        $row = $this->connection->fetchOne('SELECT id FROM units WHERE symbol = ?', [$symbol]);

        return $row !== null && $row['id'] !== $exceptId;
    }

    public function hasActiveProducts(int $id): bool
    {
        return $this->connection->fetchOne(
            'SELECT COUNT(*) AS total FROM products WHERE default_unit_id = ? AND is_active = 1',
            [$id],
        )['total'] > 0;
    }

    /**
     * Dice si hay al menos una producción con decimales en esta unidad. 12.00 es
     * un entero y no cuenta.
     */
    public function hasDecimalQuantities(int $id): bool
    {
        return $this->connection->fetchOne(
            'SELECT id FROM productions WHERE unit_id = ? AND quantity <> FLOOR(quantity) LIMIT 1',
            [$id],
        ) !== null;
    }

    /**
     * @param int $now Hora actual en segundos.
     * @return int El id de la unidad, que queda activa.
     */
    public function create(string $name, string $symbol, bool $allowsDecimals, int $now): int
    {
        $date = gmdate('Y-m-d H:i:s', $now);
        $this->connection->execute(
            'INSERT INTO units (name, symbol, allows_decimals, is_active, created_at, updated_at)
            VALUES (?, ?, ?, 1, ?, ?)',
            [$name, $symbol, $allowsDecimals, $date, $date],
        );

        return $this->connection->lastInsertId();
    }

    /**
     * Guarda solo los campos que recibe.
     *
     * @param array{name?: string, symbol?: string, allows_decimals?: bool, is_active?: bool} $changes
     *     Al menos uno. Las claves pasan al SQL como nombres de columna: deben
     *     venir de UnitInput, nunca directo del pedido.
     * @param int $now Hora actual en segundos.
     */
    public function update(int $id, array $changes, int $now): void
    {
        $columns = implode(', ', array_map(
            static fn (string $column): string => "{$column} = ?",
            array_keys($changes),
        ));

        $this->connection->execute(
            "UPDATE units SET {$columns}, updated_at = ? WHERE id = ?",
            [...array_values($changes), gmdate('Y-m-d H:i:s', $now), $id],
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function toUnit(array $row): Unit
    {
        return new Unit(
            $row['id'],
            $row['name'],
            $row['symbol'],
            $row['allows_decimals'] === 1,
            $row['is_active'] === 1,
            $row['product_count'],
            new DateTimeImmutable($row['created_at'], new DateTimeZone('UTC')),
        );
    }
}
