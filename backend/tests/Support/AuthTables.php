<?php

// Tablas users y login_attempts para las pruebas de integración de la sesión.

declare(strict_types=1);

namespace App\Tests\Support;

use App\Database\Connection;

final class AuthTables
{
    public const EMAIL = 'ana@example.com';
    public const PASSWORD = 'ejemplo2026';

    /**
     * De PASSWORD, con el costo de PasswordHasher. Es fijo porque calcularlo en
     * cada prueba las haría lentas.
     */
    public const PASSWORD_HASH = '$2y$12$euHmqZU1M/fT5MVk2Gm58eXLLBNYp7.oVJPJ8PD4Nmx.Et0QAN152';

    /** De PASSWORD, con un costo menor que el actual. */
    public const OLD_COST_HASH = '$2y$04$8p4xuJ/X06BwM5AGR.dH8.llrRNjqE5ttIspmeat7iRwAZdp4cNBm';

    public const CREATED_AT = '2026-12-01 00:00:00';

    private const MIGRATIONS = [
        __DIR__ . '/../../migrations/0001_create_users.sql',
        __DIR__ . '/../../migrations/0002_create_login_attempts.sql',
    ];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Usa las migraciones reales para probar con sus columnas y tipos.
     */
    public function create(): void
    {
        // Una corrida interrumpida pudo dejarlas.
        $this->drop();

        foreach (self::MIGRATIONS as $path) {
            $this->connection->execute((string) file_get_contents($path));
        }
    }

    public function drop(): void
    {
        // migrate.php pudo dejar change_log y productions. Van primero, en ese
        // orden, porque sus claves foráneas impiden borrar users.
        $this->connection->execute('DROP TABLE IF EXISTS change_log, productions, login_attempts, users');
    }

    /**
     * Crea una cuenta activa, con la contraseña PASSWORD y session_version 3.
     *
     * @param array<string, bool|int|string|null> $values Las columnas que deben
     *     ser distintas.
     */
    public function insertUser(array $values = []): int
    {
        $row = [
            'full_name' => 'Ana Mora',
            'email' => self::EMAIL,
            'password_hash' => self::PASSWORD_HASH,
            'role' => 'professor',
            'is_active' => true,
            'must_change_password' => false,
            'temporary_password_expires_at' => null,
            'session_version' => 3,
            'last_login_at' => null,
            'created_at' => self::CREATED_AT,
            'updated_at' => self::CREATED_AT,
            ...$values,
        ];
        $columns = implode(', ', array_keys($row));
        $marks = implode(', ', array_fill(0, count($row), '?'));

        $this->connection->execute("INSERT INTO users ({$columns}) VALUES ({$marks})", array_values($row));

        return $this->connection->lastInsertId();
    }

    /**
     * @return array<string, mixed>
     */
    public function user(int $id): array
    {
        return $this->connection->fetchOne('SELECT * FROM users WHERE id = ?', [$id]) ?? [];
    }

    /**
     * @return list<array<string, mixed>> El correo y la IP de cada fallo.
     */
    public function failures(): array
    {
        return $this->connection->fetchAll('SELECT email, ip FROM login_attempts ORDER BY id');
    }
}
