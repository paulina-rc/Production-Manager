<?php

// Comando de migraciones: aplica las pendientes y dice qué pasó.

declare(strict_types=1);

namespace App\Database;

use App\Config;
use Closure;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Lo usa backend/migrate.php. Lo que escribe nunca lleva valores de config.php.
 */
final class MigrateCommand
{
    private const SUCCESS = 0;
    private const FAILURE = 1;

    /**
     * Recibe dónde escribir para que las pruebas puedan revisarlo.
     *
     * @param Closure(string): mixed $output
     * @param Closure(string): mixed $errorOutput
     */
    public function __construct(
        private readonly string $configPath,
        private readonly string $directory,
        private readonly Closure $output,
        private readonly Closure $errorOutput,
    ) {
    }

    /**
     * @param string $sapi PHP_SAPI: desde dónde se cargó PHP.
     * @return int El código de salida: 0 si todo salió bien.
     */
    public function run(string $sapi): int
    {
        // Va antes que todo: desde la web no debe leer ni la configuración.
        if ($sapi !== 'cli') {
            return $this->fail('Este comando solo se puede usar desde la línea de comandos.');
        }

        try {
            $migrator = new Migrator(Connection::fromConfig(Config::load($this->configPath)));
            $pending = $migrator->pending($this->directory);
        } catch (Throwable $error) {
            return $this->fail(self::describe($error));
        }

        try {
            $applied = $migrator->run($this->directory);
        } catch (Throwable $error) {
            return $this->failAt($migrator, $pending, $error);
        }

        if ($applied === []) {
            ($this->output)("No hay migraciones pendientes.\n");
        } else {
            $this->list($applied);
        }

        return self::SUCCESS;
    }

    /**
     * Migrator se detiene en la primera que falla: es la primera que sigue
     * pendiente, y las de antes sí se aplicaron.
     *
     * @param list<string> $before Las pendientes al empezar.
     */
    private function failAt(Migrator $migrator, array $before, Throwable $error): int
    {
        try {
            $after = $migrator->pending($this->directory);
        } catch (Throwable) {
            // Si se perdió la conexión no se sabe dónde quedó; el error original
            // es el que importa.
            return $this->fail(self::describe($error));
        }

        $applied = array_values(array_diff($before, $after));

        if ($applied !== []) {
            $this->list($applied);
        }

        $place = $after === [] ? '' : "Se detuvo en {$after[0]}. ";

        return $this->fail($place . self::describe($error));
    }

    /**
     * @param list<string> $files
     */
    private function list(array $files): void
    {
        ($this->output)("Migraciones aplicadas:\n  " . implode("\n  ", $files) . "\n");
    }

    private function fail(string $message): int
    {
        ($this->errorOutput)("Error: {$message}\n");

        return self::FAILURE;
    }

    /**
     * Solo muestra el mensaje de los errores propios, que se escriben sin datos
     * de la configuración. Los de la base pueden traer su nombre, el usuario y
     * el servidor: de esos va el código, que basta para buscar la causa.
     */
    private static function describe(Throwable $error): string
    {
        // PDOException también es una RuntimeException: por eso va primero.
        if ($error instanceof PDOException) {
            $number = $error->errorInfo[1] ?? 'desconocido';

            return "La base respondió con el error {$number} (SQLSTATE {$error->getCode()}).";
        }

        if ($error instanceof RuntimeException) {
            return $error->getMessage();
        }

        return sprintf('Fallo inesperado: %s en %s:%d.', $error::class, basename($error->getFile()), $error->getLine());
    }
}
