<?php

// Lee de la tabla users lo que todos los roles pueden ver de una persona.

declare(strict_types=1);

namespace App\People;

use App\Database\Connection;
use App\Http\ListFilters;

/**
 * Está aparte de App\Users\UserRepository porque aquel lee el correo y el rol,
 * que son solo para Admin.
 */
final class PersonRepository
{
    private const SELECT = 'SELECT id, full_name, is_active FROM users';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * No usa la búsqueda de $filters: esta lista no la ofrece.
     *
     * @return array{people: list<Person>, total: int} Las personas de la página
     *     y cuántas cumplen los filtros en total.
     */
    public function list(ListFilters $filters): array
    {
        $where = $filters->isActive === null ? '' : ' WHERE is_active = ?';
        $params = $filters->isActive === null ? [] : [$filters->isActive];
        $total = $this->connection->fetchOne("SELECT COUNT(*) AS total FROM users{$where}", $params)['total'];
        $offset = ($filters->page - 1) * $filters->perPage;

        // Además de ahorrar la consulta, evita mandarle a la base un número que
        // no cabe en un entero, si piden una página enorme.
        if ($offset >= $total) {
            return ['people' => [], 'total' => $total];
        }

        // El id desempata: sin él, dos nombres iguales podrían cambiar de lugar
        // entre una página y otra.
        $rows = $this->connection->fetchAll(
            self::SELECT . "{$where} ORDER BY full_name, id LIMIT ? OFFSET ?",
            [...$params, $filters->perPage, $offset],
        );

        return ['people' => array_map(self::toPerson(...), $rows), 'total' => $total];
    }

    /**
     * Lee las personas y las bloquea hasta que termine la transacción.
     *
     * Es una sola consulta y en orden de id para que dos pedidos con las mismas
     * personas las bloqueen en el mismo orden y no se esperen entre sí.
     *
     * @param array<int> $ids Se pueden repetir.
     * @return array<int, Person> Por id. Falta la que no existe.
     */
    public function lock(array $ids): array
    {
        $unique = array_values(array_unique($ids));

        if ($unique === []) {
            return [];
        }

        $marks = implode(', ', array_fill(0, count($unique), '?'));
        $rows = $this->connection->fetchAll(
            self::SELECT . " WHERE id IN ({$marks}) ORDER BY id FOR UPDATE",
            $unique,
        );

        return array_column(array_map(self::toPerson(...), $rows), null, 'id');
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function toPerson(array $row): Person
    {
        return new Person($row['id'], $row['full_name'], $row['is_active'] === 1);
    }
}
