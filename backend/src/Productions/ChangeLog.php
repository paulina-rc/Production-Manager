<?php

// Guarda en la tabla change_log, el historial de las producciones.

declare(strict_types=1);

namespace App\Productions;

use App\Auth\User;
use App\Database\Connection;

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
     */
    public function record(int $productionId, User $actor, string $action, array $changes, int $now): void
    {
        $this->connection->execute(
            'INSERT INTO change_log (production_id, user_id, user_name, user_role, action, changes, reason, created_at)
            VALUES (?, ?, ?, ?, ?, ?, NULL, ?)',
            [
                $productionId,
                $actor->id,
                $actor->fullName,
                $actor->role->value,
                $action,
                json_encode($changes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                gmdate('Y-m-d H:i:s', $now),
            ],
        );
    }
}
