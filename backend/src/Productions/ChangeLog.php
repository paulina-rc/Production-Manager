<?php

// Guarda y lee la tabla change_log, el historial de las producciones.

declare(strict_types=1);

namespace App\Productions;

use App\Auth\User;
use App\Database\Connection;
use App\Http\ListFilters;
use DateTimeImmutable;
use DateTimeZone;

final class ChangeLog
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Debe llamarse en la misma transacción que guarda la producción.
     *
     * @param User $actor Quien hace el cambio. Se copian su nombre y su rol
     *     porque después pueden ser otros.
     * @param string $action create, update o void.
     * @param list<array<string, mixed>> $changes Los de ProductionChanges.
     * @param int $now Hora actual en segundos.
     * @param string|null $reason El de ChangeReason; null si el cambio no lleva.
     */
    public function record(
        int $productionId,
        User $actor,
        string $action,
        array $changes,
        int $now,
        ?string $reason = null,
    ): void {
        $this->connection->execute(
            'INSERT INTO change_log (production_id, user_id, user_name, user_role, action, changes, reason, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $productionId,
                $actor->id,
                $actor->fullName,
                $actor->role->value,
                $action,
                json_encode($changes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                $reason,
                gmdate('Y-m-d H:i:s', $now),
            ],
        );
    }

    /**
     * De $filters solo usa la página: el historial no tiene otros filtros.
     *
     * @return array{changes: list<Change>, total: int} Los cambios de la página,
     *     del más nuevo al más viejo, y cuántos tiene la producción en total.
     */
    public function list(int $productionId, ListFilters $filters): array
    {
        $total = $this->connection->fetchOne(
            'SELECT COUNT(*) AS total FROM change_log WHERE production_id = ?',
            [$productionId],
        )['total'];
        $offset = ($filters->page - 1) * $filters->perPage;

        // Además de ahorrar la consulta, evita mandarle a la base un número que
        // no cabe en un entero, si piden una página enorme.
        if ($offset >= $total) {
            return ['changes' => [], 'total' => $total];
        }

        // Por id y no por hora: dos cambios pueden ser del mismo segundo.
        $rows = $this->connection->fetchAll(
            'SELECT id, user_id, user_name, user_role, action, changes, reason, created_at
            FROM change_log WHERE production_id = ? ORDER BY id DESC LIMIT ? OFFSET ?',
            [$productionId, $filters->perPage, $offset],
        );

        return ['changes' => array_map(self::toChange(...), $rows), 'total' => $total];
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function toChange(array $row): Change
    {
        return new Change(
            id: $row['id'],
            action: $row['action'],
            // No salen de users: ahí pueden haber cambiado.
            user: ['id' => $row['user_id'], 'full_name' => $row['user_name'], 'role' => $row['user_role']],
            changes: json_decode($row['changes'], true, flags: JSON_THROW_ON_ERROR),
            reason: $row['reason'],
            createdAt: new DateTimeImmutable($row['created_at'], new DateTimeZone('UTC')),
        );
    }
}
