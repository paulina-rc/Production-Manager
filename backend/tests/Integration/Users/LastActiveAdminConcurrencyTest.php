<?php

// Comprueba que quede un administrador activo aunque los dos últimos se quiten
// entre sí a la vez.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php. Su usuario
// debe tener el permiso PROCESS, para ver qué conexión está esperando.

declare(strict_types=1);

namespace App\Tests\Integration\Users;

use App\Database\Connection;
use App\Tests\Support\TestDatabase;
use App\Users\UserService;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;

final class LastActiveAdminConcurrencyTest extends UserServiceTestCase
{
    /**
     * Solo evita que la prueba se quede colgada: el resultado no depende de
     * cuánto tarde. Es menor que los 50 s que InnoDB espera por un bloqueo.
     */
    private const MAX_WAIT_SECONDS = 30;

    /** Número de error de MySQL y MariaDB: falta un permiso global. */
    private const ACCESS_DENIED = 1227;

    /** @var resource|null */
    private $process = null;

    /** @var resource|null */
    private $output = null;

    protected function tearDown(): void
    {
        // Si la prueba falló, el otro proceso puede seguir usando las tablas.
        if ($this->process !== null) {
            proc_terminate($this->process);
            fclose($this->output);
            proc_close($this->process);
        }

        parent::tearDown();
    }

    /**
     * El primer cambio pide la hora con las cuentas ya bloqueadas y antes de
     * guardar. Ahí empieza el segundo, y el primero no sigue hasta que la base
     * diga que el otro está esperando.
     *
     * @param array<string, mixed> $firstInput
     * @param array<string, mixed> $secondInput
     * @param array<string, mixed> $changed
     */
    #[DataProvider('changes')]
    public function testSecondChangeWaitsAndIsRejected(array $firstInput, array $secondInput, array $changed): void
    {
        $anaId = self::$tables->insertUser(['role' => 'admin']);
        $luisId = self::$tables->insertUser(['role' => 'admin', 'email' => 'luis@example.com']);
        $ana = self::$tables->user($anaId);
        $luis = self::$tables->user($luisId);

        $service = new UserService(self::$connection, function () use ($anaId, $secondInput): int {
            $this->startUpdate($anaId, $secondInput);
            $this->waitUntilBlocked();

            return self::NOW;
        });
        $service->update($luisId, $firstInput);

        self::assertSame('409 last_admin', stream_get_contents($this->output));
        self::assertSame($ana, self::$tables->user($anaId));
        self::assertSame([...$luis, ...$changed, 'updated_at' => self::NOW_TEXT], self::$tables->user($luisId));
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>, array<string, mixed>}>
     */
    public static function changes(): array
    {
        $deactivate = ['is_active' => false];
        // También cierra las sesiones de la cuenta.
        $deactivated = ['is_active' => 0, 'session_version' => 4];
        $changeRole = ['role' => 'professor'];

        return [
            'both deactivate' => [$deactivate, $deactivate, $deactivated],
            'both change role' => [$changeRole, $changeRole, $changeRole],
            'deactivate and change role' => [$deactivate, $changeRole, $deactivated],
        ];
    }

    /**
     * @param array<string, mixed> $input
     */
    private function startUpdate(int $id, array $input): void
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/update_user_process.php', (string) $id, json_encode($input)],
            // Los errores van con la salida, para que se vean si la prueba falla.
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
        );
        self::assertIsResource($process);

        $this->process = $process;
        $this->output = $pipes[1];
    }

    private function waitUntilBlocked(): void
    {
        $connectionId = trim((string) fgets($this->output));
        self::assertMatchesRegularExpression('/^\d+$/', $connectionId);

        $monitor = TestDatabase::connect();
        $deadline = time() + self::MAX_WAIT_SECONDS;

        while (time() < $deadline) {
            if (self::isWaiting($monitor, (int) $connectionId)) {
                return;
            }

            if (!proc_get_status($this->process)['running']) {
                self::fail('El segundo cambio no esperó al primero: ' . stream_get_contents($this->output));
            }

            // La base guarda esta tabla en memoria y no la actualiza si se
            // consulta más de una vez cada 0,1 s.
            usleep(200_000);
        }

        self::fail('El segundo cambio no terminó ni quedó esperando.');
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

            // Falla y no se salta: sin el permiso, esta regla quedaría sin probar.
            self::fail(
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
