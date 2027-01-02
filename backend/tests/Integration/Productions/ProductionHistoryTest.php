<?php

// Comprueba qué se lee en el historial de una producción, en qué orden y por
// páginas.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Productions;

use App\Auth\Role;
use App\Auth\User;
use App\Database\Connection;
use App\Http\ApiError;
use App\Productions\Change;
use App\Productions\ProductionService;
use App\Tests\Support\AuthTables;
use App\Tests\Support\CatalogTables;
use App\Tests\Support\ProductionTables;
use App\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Los tres cambios son del mismo segundo: el orden no puede salir de la hora.
 */
final class ProductionHistoryTest extends TestCase
{
    /** 2027-01-15 08:00:00 UTC, viernes también en Costa Rica. */
    private const NOW = 1_800_000_000;

    private const RAW_MATERIALS = "Piña\nAzúcar";

    private static Connection $connection;
    private static AuthTables $users;
    private static CatalogTables $catalogs;
    private static ProductionTables $tables;

    /** Quien registra y edita. */
    private User $ana;

    /** Quien anula. */
    private User $luis;

    private int $unitId;
    private int $productId;
    private int $sectionId;

    /** Registrada, editada y anulada. */
    private int $id;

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

        $this->ana = new User(self::$users->insertUser(), 'Ana Mora', AuthTables::EMAIL, Role::Professor, false);
        $luisId = self::$users->insertUser([
            'full_name' => 'Luis Vega',
            'email' => 'luis@example.com',
            'role' => 'administration',
        ]);
        $this->luis = new User($luisId, 'Luis Vega', 'luis@example.com', Role::Administration, false);
        $this->unitId = self::$catalogs->insertUnit();
        $this->productId = self::$catalogs->insertProduct($this->unitId);
        $this->sectionId = self::$catalogs->insertSection();

        $this->id = $this->createProduction();
        self::service()->update($this->id, ['quantity' => '15'], $this->ana);
        self::service()->void($this->id, ['reason' => 'Motivo de ejemplo'], $this->luis);
    }

    protected function tearDown(): void
    {
        self::$tables->drop();
        self::$catalogs->drop();
        self::$users->drop();
    }

    public function testNewestFirstWithAllTheirData(): void
    {
        $this->assertHistory();
    }

    public function testKeepsTheNamesAndTheRoleOfThatMoment(): void
    {
        self::$connection->execute(
            "UPDATE users SET full_name = CONCAT('Otro ', id), role = 'admin', is_active = 0",
        );
        self::$connection->execute("UPDATE products SET name = 'Otro producto'");

        $this->assertHistory();
    }

    public function testOnlyTheChangesOfThatProduction(): void
    {
        $otherId = $this->createProduction();

        $this->assertHistory();
        $result = self::service()->history($otherId);
        self::assertSame(['create'], self::actions($result['changes']));
        self::assertSame(1, $result['total']);
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('pages')]
    public function testPages(string $page, array $expected): void
    {
        $result = self::service()->history($this->id, $page, '2');

        self::assertSame($expected, self::actions($result['changes']));
        self::assertSame((int) $page, $result['page']);
        self::assertSame(2, $result['per_page']);
        // El total no depende de la página.
        self::assertSame(3, $result['total']);
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function pages(): array
    {
        return [
            'first' => ['1', ['void', 'update']],
            'last' => ['2', ['create']],
            'after last' => ['3', []],
            // La posición no cabe en un entero.
            'huge' => [(string) PHP_INT_MAX, []],
        ];
    }

    public function testInvalidPage(): void
    {
        $this->assertRejected(422, $this->id, [
            'page' => 'La página debe ser un número desde 1.',
            'per_page' => 'Use un número de 1 a 100.',
        ], '0', '101');
    }

    public function testMissingProductionGoesFirst(): void
    {
        $this->assertRejected(404, 999, []);
        $this->assertRejected(404, 999, [], '0', '101');
    }

    private function assertHistory(): void
    {
        $result = self::service()->history($this->id);

        $ana = ['id' => $this->ana->id, 'full_name' => 'Ana Mora', 'role' => 'professor'];
        $luis = ['id' => $this->luis->id, 'full_name' => 'Luis Vega', 'role' => 'administration'];
        $product = ['id' => $this->productId, 'name' => 'Producto de ejemplo'];
        $created = [
            ['field' => 'production_date', 'from' => null, 'to' => '2027-01-15'],
            ['field' => 'product', 'from' => null, 'to' => $product],
            ['field' => 'section', 'from' => null, 'to' => ['id' => $this->sectionId, 'name' => '10-1']],
            ['field' => 'quantity', 'from' => null, 'to' => '12.50'],
            ['field' => 'unit', 'from' => null, 'to' => ['id' => $this->unitId, 'name' => 'Kilogramo']],
            ['field' => 'raw_materials', 'from' => null, 'to' => self::RAW_MATERIALS],
            ['field' => 'processed_by', 'from' => null, 'to' => ['id' => $this->ana->id, 'name' => 'Ana Mora']],
        ];
        self::assertSame(
            [
                ['void', $luis, [], 'Motivo de ejemplo'],
                ['update', $ana, [['field' => 'quantity', 'from' => '12.50', 'to' => '15.00']], null],
                ['create', $ana, $created, null],
            ],
            array_map(
                static fn (Change $change): array
                    => [$change->action, $change->user, $change->changes, $change->reason],
                $result['changes'],
            ),
        );

        foreach ($result['changes'] as $change) {
            self::assertSame('2027-01-15 08:00:00 UTC', $change->createdAt->format('Y-m-d H:i:s e'));
        }

        self::assertSame([1, 50, 3], [$result['page'], $result['per_page'], $result['total']]);
    }

    /**
     * @param array<string, string> $fields
     */
    private function assertRejected(
        int $status,
        int $id,
        array $fields,
        ?string $page = null,
        ?string $perPage = null,
    ): void {
        try {
            self::service()->history($id, $page, $perPage);
        } catch (ApiError $error) {
            self::assertSame($status, $error->status());
            self::assertSame($fields, $error->fields());

            return;
        }

        self::fail('Se esperaba un ApiError.');
    }

    /**
     * La registra y la procesa Ana Mora.
     */
    private function createProduction(): int
    {
        return self::service()->create([
            'production_date' => '2027-01-15',
            'product_id' => $this->productId,
            'section_id' => $this->sectionId,
            'quantity' => '12.50',
            'raw_materials' => self::RAW_MATERIALS,
            'processed_by' => $this->ana->id,
        ], $this->ana)->id;
    }

    /**
     * @param list<Change> $changes
     * @return list<string>
     */
    private static function actions(array $changes): array
    {
        return array_map(static fn (Change $change): string => $change->action, $changes);
    }

    private static function service(): ProductionService
    {
        return new ProductionService(self::$connection, static fn (): int => self::NOW);
    }
}
