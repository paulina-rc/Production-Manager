<?php

// Migraciones: corre en orden los archivos SQL pendientes y anota los aplicados.

declare(strict_types=1);

namespace App\Database;

use RuntimeException;

/**
 * Cada archivo se llama NNNN_descripcion.sql, como 0001_create_users.sql, y trae
 * una sola sentencia: Connection no acepta varias juntas. Si un cambio necesita
 * más, se reparte en varios archivos.
 */
final class Migrator
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Si una migración falla, se detiene ahí y la excepción sube a quien llamó.
     * Las anteriores quedan aplicadas y anotadas.
     *
     * @return list<string> Los archivos aplicados en esta corrida.
     * @throws RuntimeException Si la carpeta o un archivo no se puede leer.
     */
    public function run(string $directory): array
    {
        // Va primero para no tocar la base si la carpeta está mal escrita.
        $files = self::files($directory);
        $this->createLog();
        $pending = $this->withoutApplied($files);

        foreach ($pending as $filename) {
            $this->apply($directory, $filename);
        }

        return $pending;
    }

    /**
     * Solo consulta: no crea la tabla de registro ni cambia nada.
     *
     * @return list<string> Los archivos sin aplicar, en orden.
     * @throws RuntimeException Si la carpeta no se puede leer.
     */
    public function pending(string $directory): array
    {
        $files = self::files($directory);

        return $this->logExists() ? $this->withoutApplied($files) : $files;
    }

    /**
     * No usa transaction(): CREATE TABLE y ALTER TABLE confirman solos, y la
     * transacción fallaría al cerrarse aunque el cambio ya esté hecho.
     *
     * Se anota después de ejecutar para que una migración que falló siga
     * pendiente. Si el servidor se cae entre los dos pasos, hay que anotarla a
     * mano. Ver docs/decisiones/0006-migraciones.md.
     */
    private function apply(string $directory, string $filename): void
    {
        $this->connection->execute(self::read($directory, $filename));
        $this->connection->execute('INSERT INTO schema_migrations (filename) VALUES (?)', [$filename]);
    }

    private function createLog(): void
    {
        $this->connection->execute(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                filename VARCHAR(255) NOT NULL PRIMARY KEY,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        );
    }

    private function logExists(): bool
    {
        $table = $this->connection->fetchOne(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            ['schema_migrations'],
        );

        return $table !== null;
    }

    /**
     * @param list<string> $files
     * @return list<string>
     */
    private function withoutApplied(array $files): array
    {
        $rows = $this->connection->fetchAll('SELECT filename FROM schema_migrations');

        return array_values(array_diff($files, array_column($rows, 'filename')));
    }

    /**
     * @return list<string> Solo los nombres, sin la ruta, porque así se anotan:
     *     la carpeta cambia de una computadora a otra.
     */
    private static function files(string $directory): array
    {
        if (!is_dir($directory)) {
            throw new RuntimeException("No existe la carpeta de migraciones: {$directory}.");
        }

        $paths = glob($directory . '/*.sql');

        if ($paths === false) {
            throw new RuntimeException("No se puede leer la carpeta de migraciones: {$directory}.");
        }

        $files = array_map(basename(...), $paths);
        sort($files, SORT_STRING);

        return $files;
    }

    private static function read(string $directory, string $filename): string
    {
        // Con @ no sale el aviso de PHP: el error de abajo ya dice qué pasó.
        $sql = @file_get_contents("{$directory}/{$filename}");

        if ($sql === false) {
            throw new RuntimeException("No se puede leer la migración {$filename}.");
        }

        return $sql;
    }
}
