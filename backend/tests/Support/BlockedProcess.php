<?php

// Segundo proceso que queda esperando un bloqueo, para probar dos pedidos a la
// vez.
//
// El usuario de la base de pruebas debe tener el permiso PROCESS, para ver qué
// conexión está esperando.

declare(strict_types=1);

namespace App\Tests\Support;

use App\Database\Connection;
use PDOException;
use PHPUnit\Framework\Assert;

/**
 * El archivo que corre debe escribir primero el id de su conexión, en una línea,
 * y al terminar, su resultado.
 */
final class BlockedProcess
{
    /**
     * Solo evita que la prueba se quede colgada: el resultado no depende de
     * cuánto tarde. Es menor que los 50 s que InnoDB espera por un bloqueo.
     */
    private const MAX_WAIT_SECONDS = 30;

    /** Número de error de MySQL y MariaDB: falta un permiso global. */
    private const ACCESS_DENIED = 1227;

    /**
     * @param resource $process
     * @param resource $output
     */
    private function __construct(private $process, private $output)
    {
    }

    public static function start(string $script, string ...$arguments): self
    {
        $process = proc_open(
            [PHP_BINARY, $script, ...$arguments],
            // Los errores van con la salida, para que se vean si la prueba falla.
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
        );
        Assert::assertIsResource($process);

        return new self($process, $pipes[1]);
    }

    /**
     * No sigue hasta que la base diga que el proceso está esperando.
     */
    public function waitUntilBlocked(): void
    {
        $connectionId = trim((string) fgets($this->output));
        Assert::assertMatchesRegularExpression('/^\d+$/', $connectionId);

        $monitor = TestDatabase::connect();
        $deadline = time() + self::MAX_WAIT_SECONDS;

        while (time() < $deadline) {
            if (self::isWaiting($monitor, (int) $connectionId)) {
                return;
            }

            if (!proc_get_status($this->process)['running']) {
                Assert::fail('El segundo cambio no esperó al primero: ' . $this->result());
            }

            // La base guarda esta tabla en memoria y no la actualiza si se
            // consulta más de una vez cada 0,1 s.
            usleep(200_000);
        }

        Assert::fail('El segundo cambio no terminó ni quedó esperando.');
    }

    /**
     * Espera a que el proceso termine y devuelve lo que escribió.
     */
    public function result(): string
    {
        return (string) stream_get_contents($this->output);
    }

    /**
     * Va en tearDown(): si la prueba falló, el proceso puede seguir usando las
     * tablas.
     */
    public function close(): void
    {
        proc_terminate($this->process);
        fclose($this->output);
        proc_close($this->process);
    }

    private static function isWaiting(Connection $monitor, int $connectionId): bool
    {
        try {
            return $monitor->fetchOne(
                "SELECT 1 FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id = ? AND trx_state = 'LOCK WAIT'",
                [$connectionId],
            ) !== null;
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? null) !== self::ACCESS_DENIED) {
                throw $error;
            }

            // Falla y no se salta: sin el permiso, la regla quedaría sin probar.
            Assert::fail(
                'Esta prueba necesita que el usuario de la base de pruebas tenga el permiso PROCESS. '
                . 'Con un administrador de la base: ' . self::grantStatement($monitor),
            );
        }
    }

    /**
     * El comando con el usuario y el host que la base reconoció, que pueden no
     * ser los de TEST_DB_USER y TEST_DB_HOST.
     */
    private static function grantStatement(Connection $monitor): string
    {
        $account = $monitor->fetchOne(
            "SELECT SUBSTRING_INDEX(CURRENT_USER(), '@', 1) AS name, SUBSTRING_INDEX(CURRENT_USER(), '@', -1) AS host",
        );

        return "GRANT PROCESS ON *.* TO '{$account['name']}'@'{$account['host']}';";
    }
}
