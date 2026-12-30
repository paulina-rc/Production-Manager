<?php

// Comprueba que nunca quede un producto activo con una unidad inactiva, aunque
// dos pedidos lleguen a la vez.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php. Su usuario
// debe tener el permiso PROCESS: ver tests/Support/BlockedProcess.php.

declare(strict_types=1);

namespace App\Tests\Integration\Catalogs;

use App\Catalogs\ProductService;
use App\Catalogs\UnitService;
use App\Database\Connection;
use App\Tests\Support\AuthTables;
use App\Tests\Support\BlockedProcess;
use App\Tests\Support\CatalogTables;
use App\Tests\Support\ProductionTables;
use App\Tests\Support\TestDatabase;
use Closure;
use PHPUnit\Framework\TestCase;

/**
 * El primer pedido pide la hora con la unidad ya bloqueada y antes de guardar.
 * Ahí empieza el segundo, y el primero no sigue hasta que la base diga que el
 * otro está esperando.
 */
final class UnitInUseConcurrencyTest extends TestCase
{
    /** 2027-01-15 08:00:00 UTC. */
    private const NOW = 1_800_000_000;

    private const DEACTIVATE = ['is_active' => false];
    private const REACTIVATE = ['is_active' => true];

    private static Connection $connection;
    private static CatalogTables $tables;
    private static AuthTables $users;
    private static ProductionTables $productions;

    private ?BlockedProcess $process = null;
    private int $unitId;

    public static function setUpBeforeClass(): void
    {
        self::$connection = TestDatabase::connect();
        self::$tables = new CatalogTables(self::$connection);
        self::$users = new AuthTables(self::$connection);
        self::$productions = new ProductionTables(self::$connection);
    }

    protected function setUp(): void
    {
        // productions apunta a las demás.
        self::$users->create();
        self::$tables->create();
        self::$productions->create();
        $this->unitId = self::$tables->insertUnit();
    }

    protected function tearDown(): void
    {
        $this->process?->close();
        self::$productions->drop();
        self::$tables->drop();
        self::$users->drop();
    }

    public function testUnitIsDeactivatedWhileCreatingProduct(): void
    {
        $clock = $this->clockStarting('update_unit', $this->unitId, self::DEACTIVATE);

        $product = (new ProductService(self::$connection, $clock))->create($this->newProduct());

        $this->assertSecondGets('409 unit_in_use');
        self::assertTrue($product->isActive);
        self::assertSame(1, self::$tables->unit($this->unitId)['is_active']);
    }

    public function testUnitIsDeactivatedWhileReactivatingProduct(): void
    {
        $productId = self::$tables->insertProduct($this->unitId, self::DEACTIVATE);
        $clock = $this->clockStarting('update_unit', $this->unitId, self::DEACTIVATE);

        (new ProductService(self::$connection, $clock))->update($productId, self::REACTIVATE);

        $this->assertSecondGets('409 unit_in_use');
        self::assertSame(1, self::$tables->product($productId)['is_active']);
        self::assertSame(1, self::$tables->unit($this->unitId)['is_active']);
    }

    public function testProductIsCreatedWhileDeactivatingUnit(): void
    {
        $this->deactivateUnitWhile('create_product', 0, $this->newProduct());

        $this->assertSecondGets('422 validation_failed default_unit_id');
        self::assertSame(0, self::$connection->fetchOne('SELECT COUNT(*) AS total FROM products')['total']);
    }

    public function testProductIsReactivatedWhileDeactivatingUnit(): void
    {
        $productId = self::$tables->insertProduct($this->unitId, self::DEACTIVATE);
        $before = self::$tables->product($productId);

        $this->deactivateUnitWhile('update_product', $productId, self::REACTIVATE);

        $this->assertSecondGets('409 unit_inactive');
        self::assertSame($before, self::$tables->product($productId));
    }

    public function testProductChangesToUnitWhileDeactivatingIt(): void
    {
        $productId = self::$tables->insertProduct(self::$tables->insertUnit(['name' => 'Litro', 'symbol' => 'L']));
        $before = self::$tables->product($productId);

        $this->deactivateUnitWhile('update_product', $productId, ['default_unit_id' => $this->unitId]);

        $this->assertSecondGets('422 validation_failed default_unit_id');
        self::assertSame($before, self::$tables->product($productId));
    }

    /**
     * @param array<string, mixed> $input
     */
    private function deactivateUnitWhile(string $action, int $id, array $input): void
    {
        $clock = $this->clockStarting($action, $id, $input);

        $unit = (new UnitService(self::$connection, $clock))->update($this->unitId, self::DEACTIVATE);

        self::assertFalse($unit->isActive);
    }

    /**
     * @param array<string, mixed> $input
     * @return Closure(): int
     */
    private function clockStarting(string $action, int $id, array $input): Closure
    {
        return function () use ($action, $id, $input): int {
            $this->process = BlockedProcess::start(
                __DIR__ . '/catalog_process.php',
                $action,
                (string) $id,
                json_encode($input),
            );
            $this->process->waitUntilBlocked();

            return self::NOW;
        };
    }

    private function assertSecondGets(string $expected): void
    {
        self::assertSame($expected, $this->process->result());
        self::assertSame(
            [],
            self::$connection->fetchAll(
                'SELECT products.id FROM products JOIN units ON units.id = products.default_unit_id
                WHERE products.is_active = 1 AND units.is_active = 0',
            ),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function newProduct(): array
    {
        return ['name' => 'Producto nuevo', 'default_unit_id' => $this->unitId];
    }
}
