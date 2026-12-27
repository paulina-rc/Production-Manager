<?php

// Lee las cuentas de la tabla users y anota sus ingresos.

declare(strict_types=1);

namespace App\Auth;

use App\Database\Connection;
use DateTimeImmutable;
use DateTimeZone;

final class DatabaseAccountRepository implements AccountRepository
{
    private const SELECT = 'SELECT id, full_name, email, password_hash, role, is_active,
            must_change_password, temporary_password_expires_at, session_version
        FROM users';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function findById(int $id): ?Account
    {
        return self::toAccount($this->connection->fetchOne(self::SELECT . ' WHERE id = ?', [$id]));
    }

    /**
     * No distingue mayúsculas ni tildes, igual que el índice único del correo.
     */
    public function findByEmail(string $email): ?Account
    {
        return self::toAccount($this->connection->fetchOne(self::SELECT . ' WHERE email = ?', [$email]));
    }

    public function recordLogin(int $id, int $now, ?string $newHash): void
    {
        $this->connection->execute(
            'UPDATE users SET last_login_at = ?, password_hash = COALESCE(?, password_hash) WHERE id = ?',
            [gmdate('Y-m-d H:i:s', $now), $newHash, $id],
        );
    }

    /**
     * @param array<string, mixed>|null $row
     */
    private static function toAccount(?array $row): ?Account
    {
        if ($row === null) {
            return null;
        }

        $expiresAt = $row['temporary_password_expires_at'];

        return new Account(
            new User(
                $row['id'],
                $row['full_name'],
                $row['email'],
                Role::from($row['role']),
                $row['must_change_password'] === 1,
            ),
            $row['password_hash'],
            $row['is_active'] === 1,
            $row['session_version'],
            $expiresAt === null ? null : new DateTimeImmutable($expiresAt, new DateTimeZone('UTC')),
        );
    }
}
