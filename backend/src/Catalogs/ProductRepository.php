<?php

// Lee y guarda en la tabla products.

declare(strict_types=1);

namespace App\Catalogs;

use App\Database\Connection;
use App\Database\LikePattern;
use App\Http\ListFilters;
use DateTimeImmutable;
use DateTimeZone;

final class ProductRepository
{
    // Las producciones se cuentan aquí mismo para no hacer una consulta por producto.
    private const SELECT = 'SELECT products.id, products.name, products.is_active, products.created_at,
            units.id AS unit_id, units.name AS unit_name, units.symbol AS unit_symbol,
            units.allows_decimals AS unit_allows_decimals,
            (SELECT COUNT(*) FROM productions WHERE productions.product_id = products.id) AS production_count
        FROM products
        JOIN units ON units.id = products.default_unit_id';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function find(int $id): ?Product
    {
        $row = $this->connection->fetchOne(self::SELECT . ' WHERE products.id = ?', [$id]);

        return $row === null ? null : self::toProduct($row);
    }

    /**
     * Bloquea el producto hasta que termine la transacción. No une la unidad
     * porque FOR UPDATE también la bloquearía.
     *
     * @return array{default_unit_id: int, is_active: bool}|null null si no
     *     existe.
     */
    public function lock(int $id): ?array
    {
        $row = $this->connection->fetchOne(
            'SELECT default_unit_id, is_active FROM products WHERE id = ? FOR UPDATE',
            [$id],
        );

        return $row === null ? null : [...$row, 'is_active' => $row['is_active'] === 1];
    }

    /**
     * @return array{products: list<Product>, total: int} Los productos de la
     *     página y cuántos cumplen los filtros en total.
     */
    public function list(ListFilters $filters): array
    {
        [$where, $params] = self::conditions($filters);
        $total = $this->connection->fetchOne("SELECT COUNT(*) AS total FROM products{$where}", $params)['total'];
        $offset = ($filters->page - 1) * $filters->perPage;

        // Además de ahorrar la consulta, evita mandarle a la base un número que
        // no cabe en un entero, si piden una página enorme.
        if ($offset >= $total) {
            return ['products' => [], 'total' => $total];
        }

        $rows = $this->connection->fetchAll(
            self::SELECT . "{$where} ORDER BY products.name, products.id LIMIT ? OFFSET ?",
            [...$params, $filters->perPage, $offset],
        );

        return ['products' => array_map(self::toProduct(...), $rows), 'total' => $total];
    }

    /**
     * Cuenta también los inactivos. Compara igual que el índice único: sin
     * distinguir mayúsculas ni tildes, y con la ñ como n.
     *
     * @param int|null $exceptId El producto que se edita, que puede conservar el
     *     suyo.
     */
    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        $row = $this->connection->fetchOne('SELECT id FROM products WHERE name = ?', [$name]);

        return $row !== null && $row['id'] !== $exceptId;
    }

    /**
     * @param int $now Hora actual en segundos.
     * @return int El id del producto, que queda activo.
     */
    public function create(string $name, int $unitId, int $now): int
    {
        $date = gmdate('Y-m-d H:i:s', $now);
        $this->connection->execute(
            'INSERT INTO products (name, default_unit_id, is_active, created_at, updated_at) VALUES (?, ?, 1, ?, ?)',
            [$name, $unitId, $date, $date],
        );

        return $this->connection->lastInsertId();
    }

    /**
     * Guarda solo los campos que recibe.
     *
     * @param array{name?: string, default_unit_id?: int, is_active?: bool} $changes
     *     Al menos uno. Las claves pasan al SQL como nombres de columna: deben
     *     venir de ProductInput, nunca directo del pedido.
     * @param int $now Hora actual en segundos.
     */
    public function update(int $id, array $changes, int $now): void
    {
        $columns = implode(', ', array_map(
            static fn (string $column): string => "{$column} = ?",
            array_keys($changes),
        ));

        $this->connection->execute(
            "UPDATE products SET {$columns}, updated_at = ? WHERE id = ?",
            [...array_values($changes), gmdate('Y-m-d H:i:s', $now), $id],
        );
    }

    /**
     * @return array{string, list<bool|string>} El WHERE, vacío si no hay
     *     filtros, y sus parámetros.
     */
    private static function conditions(ListFilters $filters): array
    {
        $conditions = [];
        $params = [];

        if ($filters->isActive !== null) {
            $conditions[] = 'products.is_active = ?';
            $params[] = $filters->isActive;
        }

        if ($filters->search !== null) {
            $conditions[] = "products.name LIKE ? ESCAPE '!'";
            $params[] = LikePattern::contains($filters->search);
        }

        return [$conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions), $params];
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function toProduct(array $row): Product
    {
        return new Product(
            $row['id'],
            $row['name'],
            [
                'id' => $row['unit_id'],
                'name' => $row['unit_name'],
                'symbol' => $row['unit_symbol'],
                'allows_decimals' => $row['unit_allows_decimals'] === 1,
            ],
            $row['is_active'] === 1,
            $row['production_count'],
            new DateTimeImmutable($row['created_at'], new DateTimeZone('UTC')),
        );
    }
}
