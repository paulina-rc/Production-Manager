<?php

// Lee y guarda en la tabla users lo que necesita la administración de cuentas.

declare(strict_types=1);

namespace App\Users;

use App\Auth\DatabaseAccountRepository;
use App\Auth\Role;
use App\Database\Connection;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Está aparte de App\Auth\AccountRepository porque aquel entrega el hash de la
 * contraseña, que aquí no se debe leer.
 */
final class UserRepository
{
    private const SELECT = 'SELECT id, full_name, email, role, is_active, must_change_password,
            temporary_password_expires_at, last_login_at, created_at
        FROM users';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function find(int $id): ?UserAccount
    {
        $row = $this->connection->fetchOne(self::SELECT . ' WHERE id = ?', [$id]);

        return $row === null ? null : self::toUser($row);
    }

    /**
     * Lee la cuenta y la bloquea hasta que termine la transacción.
     *
     * @return array<int, UserAccount> La cuenta, por id; vacío si no existe.
     */
    public function lock(int $id): array
    {
        return $this->fetchLocked('id = ?', [$id]);
    }

    /**
     * Lee y bloquea la cuenta junto con todos los administradores activos, hasta
     * que termine la transacción. Otro pedido que use este método espera aquí y,
     * al seguir, lee lo que este guardó.
     *
     * Es una sola consulta y en orden de id para que dos pedidos bloqueen las
     * filas en el mismo orden. Si cada uno bloqueara primero su cuenta y después
     * las demás, se esperarían entre sí y la base cancelaría uno.
     *
     * @return array<int, UserAccount> Por id. La cuenta falta si no existe.
     */
    public function lockWithActiveAdmins(int $id): array
    {
        return $this->fetchLocked('id = ? OR (role = ? AND is_active = 1)', [$id, Role::Admin->value]);
    }

    /**
     * @return array{users: list<UserAccount>, total: int} Las cuentas de la
     *     página y cuántas cumplen los filtros en total.
     */
    public function list(UserFilters $filters): array
    {
        [$where, $params] = self::conditions($filters);
        $total = $this->connection->fetchOne("SELECT COUNT(*) AS total FROM users{$where}", $params)['total'];
        $offset = ($filters->page - 1) * $filters->perPage;

        // Además de ahorrar la consulta, evita mandarle a la base un número que
        // no cabe en un entero, si piden una página enorme.
        if ($offset >= $total) {
            return ['users' => [], 'total' => $total];
        }

        // El id desempata: sin él, dos nombres iguales podrían cambiar de lugar
        // entre una página y otra.
        $rows = $this->connection->fetchAll(
            self::SELECT . "{$where} ORDER BY full_name, id LIMIT ? OFFSET ?",
            [...$params, $filters->perPage, $offset],
        );

        return ['users' => array_map(self::toUser(...), $rows), 'total' => $total];
    }

    /**
     * Cuenta también las inactivas. No distingue mayúsculas ni tildes, igual que
     * el índice único del correo.
     *
     * @param int|null $exceptId La cuenta que se edita, que puede conservar el
     *     suyo.
     */
    public function emailExists(string $email, ?int $exceptId = null): bool
    {
        $row = $this->connection->fetchOne('SELECT id FROM users WHERE email = ?', [$email]);

        return $row !== null && $row['id'] !== $exceptId;
    }

    /**
     * Crea una cuenta activa que debe cambiar la contraseña al entrar.
     *
     * @param int $now Hora actual en segundos.
     * @return int El id de la cuenta.
     */
    public function create(
        string $fullName,
        string $email,
        Role $role,
        string $passwordHash,
        DateTimeImmutable $expiresAt,
        int $now,
    ): int {
        // Es la misma cuenta nueva que hace create-admin.php: con un solo INSERT
        // no pueden quedar distintas.
        (new DatabaseAccountRepository($this->connection))
            ->createWithTemporaryPassword($fullName, $email, $role, $passwordHash, $expiresAt, $now);

        return $this->connection->lastInsertId();
    }

    /**
     * Guarda solo los campos que recibe, para no pisar otro cambio hecho a la
     * vez en los demás.
     *
     * @param array{full_name?: string, email?: string, role?: string, is_active?: bool} $changes
     *     Al menos uno. Las claves pasan al SQL como nombres de columna: deben
     *     venir de UserInput, nunca directo del pedido.
     * @param bool $closeSessions Si también sube session_version, lo que cierra
     *     las sesiones de la cuenta.
     * @param int $now Hora actual en segundos.
     */
    public function update(int $id, array $changes, bool $closeSessions, int $now): void
    {
        $columns = implode(', ', array_map(
            static fn (string $column): string => "{$column} = ?",
            array_keys($changes),
        ));

        if ($closeSessions) {
            $columns .= ', session_version = session_version + 1';
        }

        $this->connection->execute(
            "UPDATE users SET {$columns}, updated_at = ? WHERE id = ?",
            [...array_values($changes), gmdate('Y-m-d H:i:s', $now), $id],
        );
    }

    /**
     * Pone una contraseña temporal y sube session_version, lo que cierra las
     * sesiones de la cuenta. A diferencia de recoverAccess(), no la reactiva.
     *
     * @param int $now Hora actual en segundos.
     */
    public function setTemporaryPassword(int $id, string $passwordHash, DateTimeImmutable $expiresAt, int $now): void
    {
        $this->connection->execute(
            'UPDATE users
            SET password_hash = ?, must_change_password = 1, temporary_password_expires_at = ?,
                session_version = session_version + 1, updated_at = ?
            WHERE id = ?',
            [
                $passwordHash,
                gmdate('Y-m-d H:i:s', $expiresAt->getTimestamp()),
                gmdate('Y-m-d H:i:s', $now),
                $id,
            ],
        );
    }

    /**
     * @param list<int|string> $params
     * @return array<int, UserAccount>
     */
    private function fetchLocked(string $condition, array $params): array
    {
        $rows = $this->connection->fetchAll(self::SELECT . " WHERE {$condition} ORDER BY id FOR UPDATE", $params);

        return array_column(array_map(self::toUser(...), $rows), null, 'id');
    }

    /**
     * @return array{string, list<bool|string>} El WHERE, vacío si no hay
     *     filtros, y sus parámetros.
     */
    private static function conditions(UserFilters $filters): array
    {
        $conditions = [];
        $params = [];

        if ($filters->role !== null) {
            $conditions[] = 'role = ?';
            $params[] = $filters->role->value;
        }

        if ($filters->isActive !== null) {
            $conditions[] = 'is_active = ?';
            $params[] = $filters->isActive;
        }

        if ($filters->search !== null) {
            $conditions[] = "(full_name LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!')";
            // Se escapan para que % y _ se busquen como texto.
            $pattern = '%' . strtr($filters->search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            array_push($params, $pattern, $pattern);
        }

        return [$conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions), $params];
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function toUser(array $row): UserAccount
    {
        return new UserAccount(
            $row['id'],
            $row['full_name'],
            $row['email'],
            Role::from($row['role']),
            $row['is_active'] === 1,
            $row['must_change_password'] === 1,
            self::toDate($row['temporary_password_expires_at']),
            self::toDate($row['last_login_at']),
            self::toDate($row['created_at']),
        );
    }

    private static function toDate(?string $value): ?DateTimeImmutable
    {
        return $value === null ? null : new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }
}
