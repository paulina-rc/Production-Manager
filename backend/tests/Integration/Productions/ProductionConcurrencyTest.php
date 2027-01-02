<?php

// Comprueba que registrar, editar y anular una producción cumpla las reglas aunque otro
// pedido cambie la misma producción, su unidad o su producto a la vez.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php. Su usuario
// debe tener el permiso PROCESS: ver tests/Support/BlockedProcess.php.

declare(strict_types=1);

namespace App\Tests\Integration\Productions;

use App\Auth\Role;
use App\Auth\User;
use App\Catalogs\ProductService;
use App\Catalogs\UnitService;
use App\Database\Connection;
use App\Productions\ProductionService;
use App\Tests\Support\AuthTables;
use App\Tests\Support\BlockedProcess;
use App\Tests\Support\CatalogTables;
use App\Tests\Support\ProductionTables;
use App\Tests\Support\TestDatabase;
use Closure;
use PHPUnit\Framework\TestCase;

/**
 * El segundo pedido empieza cuando el primero ya bloqueó lo que cambia, y el
 * primero no termina hasta que la base diga que el otro está esperando.
 */
final class ProductionConcurrencyTest extends TestCase
{
    /** 2027-01-15 08:00:00 UTC, viernes también en Costa Rica. */
    private const NOW = 1_800_000_000;

    private const WITHOUT_DECIMALS = ['allows_decimals' => false];

    private static Connection $connection;
    private static AuthTables $users;
    private static CatalogTables $catalogs;
    private static ProductionTables $tables;

    private ?BlockedProcess $process = null;
    private int $userId;
    private int $unitId;
    private int $productId;
    private int $sectionId;

    public static function setUpBeforeClass(): void
    {
        self::$connection = TestDatabase::connect();
        self::$users = new AuthTables(self::$connection);
        self::$catalogs = new CatalogTables(self::$connection);
        self::$tables = new ProductionTables(self::$connection);
    }

    protected function setUp(): void
    {
        self::$users->create();
        self::$catalogs->create();
        self::$tables->create();
        $this->userId = self::$users->insertUser();
        $this->unitId = self::$catalogs->insertUnit();
        $this->productId = self::$catalogs->insertProduct($this->unitId);
        $this->sectionId = self::$catalogs->insertSection();
    }

    protected function tearDown(): void
    {
        $this->process?->close();
        self::$tables->drop();
        self::$catalogs->drop();
        self::$users->drop();
    }

    public function testProductionIsCreatedWhileUnitLosesDecimals(): void
    {
        $service = new UnitService(self::$connection, $this->clockStartingProduction());

        self::assertFalse($service->update($this->unitId, self::WITHOUT_DECIMALS)->allowsDecimals);

        self::assertSame('422 validation_failed quantity', $this->process->result());
        self::assertNothingSaved();
    }

    public function testUnitLosesDecimalsWhileCreatingProduction(): void
    {
        // El servicio pide la hora antes de bloquear, así que el reloj no sirve
        // para empezar el segundo. La transacción de afuera deja la producción
        // guardada, pero sin confirmar.
        self::$connection->transaction(function (): void {
            (new ProductionService(self::$connection, static fn (): int => self::NOW))->create(
                $this->newProduction(),
                $this->actor(),
            );
            $this->startSecond('update_unit', $this->unitId, self::WITHOUT_DECIMALS);
        });

        self::assertSame('409 unit_has_decimals', $this->process->result());
        self::assertSame(1, self::$catalogs->unit($this->unitId)['allows_decimals']);
        self::assertSame(['12.50'], array_column(self::$tables->productions(), 'quantity'));
        self::assertCount(1, self::$tables->changeLog());
    }

    public function testProductionIsCreatedWhileProductIsDeactivated(): void
    {
        $service = new ProductService(self::$connection, $this->clockStartingProduction());

        self::assertFalse($service->update($this->productId, ['is_active' => false])->isActive);

        self::assertSame('422 validation_failed product_id', $this->process->result());
        self::assertNothingSaved();
    }

    public function testTwoEditsOfTheSameProduction(): void
    {
        $id = $this->insertProduction();
        $service = $this->serviceStarting('update_production', $id, ['quantity' => '20']);

        $first = $service->update($id, ['quantity' => '15', 'raw_materials' => 'Otra'], $this->actor());

        self::assertSame('saved', $this->process->result());
        self::assertSame('15.00', $first->quantity);
        $saved = self::$tables->productions()[0];
        self::assertSame(['20.00', 'Otra'], [$saved['quantity'], $saved['raw_materials']]);
        self::assertSame(
            [
                [
                    ['field' => 'quantity', 'from' => '12.50', 'to' => '15.00'],
                    ['field' => 'raw_materials', 'from' => 'Materia prima de ejemplo', 'to' => 'Otra'],
                ],
                [['field' => 'quantity', 'from' => '15.00', 'to' => '20.00']],
            ],
            array_map(
                static fn (array $row): array => json_decode($row['changes'], true),
                self::$tables->changeLog(),
            ),
        );
    }

    public function testTwoVoidsOfTheSameProduction(): void
    {
        $id = $this->insertProduction();
        $service = $this->serviceStarting('void_production', $id, ['reason' => 'Segundo motivo']);

        $service->void($id, ['reason' => 'Primer motivo'], $this->actor());

        self::assertSame('409 production_voided', $this->process->result());
        self::assertSame(['Primer motivo'], array_column(self::$tables->productions(), 'void_reason'));
        self::assertSame(['Primer motivo'], array_column(self::$tables->changeLog(), 'reason'));
    }

    public function testProductionIsEditedWhileVoiding(): void
    {
        $id = $this->insertProduction();
        $service = $this->serviceStarting('update_production', $id, ['quantity' => '20']);

        $service->void($id, ['reason' => 'Motivo de ejemplo'], $this->actor());

        self::assertSame('409 production_voided', $this->process->result());
        self::assertSame(['12.50'], array_column(self::$tables->productions(), 'quantity'));
        self::assertSame(['void'], array_column(self::$tables->changeLog(), 'action'));
    }

    public function testProductionIsVoidedWhileEditing(): void
    {
        $id = $this->insertProduction();
        $service = $this->serviceStarting('void_production', $id, ['reason' => 'Motivo de ejemplo']);

        $service->update($id, ['quantity' => '15'], $this->actor());

        self::assertSame('saved', $this->process->result());
        $saved = self::$tables->productions()[0];
        self::assertSame(['15.00', 'Motivo de ejemplo'], [$saved['quantity'], $saved['void_reason']]);
        self::assertSame(['update', 'void'], array_column(self::$tables->changeLog(), 'action'));
    }

    /**
     * update() y void() piden la hora con la producción ya bloqueada: ahí empieza
     * el segundo pedido.
     *
     * @param array<string, mixed> $input Los datos del segundo.
     */
    private function serviceStarting(string $action, int $id, array $input): ProductionService
    {
        return new ProductionService(self::$connection, function () use ($action, $id, $input): int {
            $this->startSecond($action, $id, $input);

            return self::NOW;
        });
    }

    /**
     * Los servicios de los catálogos piden la hora después de bloquear y antes de
     * guardar: ahí empieza el segundo pedido.
     *
     * @return Closure(): int
     */
    private function clockStartingProduction(): Closure
    {
        return function (): int {
            $this->startSecond('create_production', 0, $this->newProduction());

            return self::NOW;
        };
    }

    /**
     * @param array<string, mixed> $input
     */
    private function startSecond(string $action, int $id, array $input): void
    {
        $this->process = BlockedProcess::start(
            __DIR__ . '/production_process.php',
            $action,
            (string) $id,
            (string) $this->userId,
            (string) self::NOW,
            json_encode($input, JSON_THROW_ON_ERROR),
        );
        $this->process->waitUntilBlocked();
    }

    /**
     * Crea una producción de 12.50 que registró y procesó quien hace los pedidos.
     */
    private function insertProduction(): int
    {
        return self::$tables->insertProduction([
            'product_id' => $this->productId,
            'section_id' => $this->sectionId,
            'unit_id' => $this->unitId,
            'registered_by' => $this->userId,
            'processed_by' => $this->userId,
        ]);
    }

    private function actor(): User
    {
        return new User($this->userId, 'Ana Mora', AuthTables::EMAIL, Role::Professor, false);
    }

    /**
     * @return array<string, mixed>
     */
    private function newProduction(): array
    {
        return [
            'production_date' => '2027-01-15',
            'product_id' => $this->productId,
            'section_id' => $this->sectionId,
            'quantity' => '12.50',
            'raw_materials' => 'Materia prima de ejemplo',
            'processed_by' => $this->userId,
        ];
    }

    private static function assertNothingSaved(): void
    {
        self::assertSame([], self::$tables->productions());
        self::assertSame([], self::$tables->changeLog());
    }
}
