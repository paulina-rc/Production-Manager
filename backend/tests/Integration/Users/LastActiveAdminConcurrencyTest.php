<?php

// Comprueba que quede un administrador activo aunque los dos últimos se quiten
// entre sí a la vez.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php. Su usuario
// debe tener el permiso PROCESS, para ver qué conexión está esperando.

declare(strict_types=1);

namespace App\Tests\Integration\Users;

use App\Tests\Support\BlockedProcess;
use App\Users\UserService;
use PHPUnit\Framework\Attributes\DataProvider;

final class LastActiveAdminConcurrencyTest extends UserServiceTestCase
{
    private ?BlockedProcess $process = null;

    protected function tearDown(): void
    {
        $this->process?->close();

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
            $this->process = BlockedProcess::start(
                __DIR__ . '/update_user_process.php',
                (string) $anaId,
                json_encode($secondInput),
            );
            $this->process->waitUntilBlocked();

            return self::NOW;
        });
        $service->update($luisId, $firstInput);

        self::assertSame('409 last_admin', $this->process->result());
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
}
