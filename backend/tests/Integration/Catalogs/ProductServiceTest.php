<?php

// Comprueba las reglas de los productos: unidad, repetidos, estado y lista.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Catalogs;

use App\Catalogs\Product;
use App\Catalogs\ProductService;
use App\Database\Connection;
use App\Http\ApiError;
use App\Tests\Support\AuthTables;
use App\Tests\Support\CatalogTables;
use App\Tests\Support\ProductionTables;
use App\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProductServiceTest extends TestCase
{
    /** 2027-01-15 08:00:00 UTC. */
    private const NOW = 1_800_000_000;
    private const NOW_TEXT = '2027-01-15 08:00:00';
    private const MISSING_ID = 999;

    private const NAME_TAKEN = ['name' => 'Ya hay un producto con ese nombre.'];
    private const UNIT_NOT_ACTIVE = ['default_unit_id' => 'Elija una unidad activa.'];

    private static Connection $connection;
    private static CatalogTables $tables;
    private static AuthTables $users;
    private static ProductionTables $productions;

    /** Activa. */
    private int $kilogram;

    /** Activa. */
    private int $liter;

    /** Inactiva. */
    private int $box;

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
        $this->kilogram = self::$tables->insertUnit();
        $this->liter = self::$tables->insertUnit(['name' => 'Litro', 'symbol' => 'L']);
        $this->box = self::$tables->insertUnit([
            'name' => 'Caja',
            'symbol' => 'caja',
            'allows_decimals' => false,
            'is_active' => false,
        ]);
    }

    protected function tearDown(): void
    {
        self::$productions->drop();
        self::$tables->drop();
        self::$users->drop();
    }

    public function testCreate(): void
    {
        $product = self::service()->create([
            'name' => ' Piña ',
            'default_unit_id' => $this->kilogram,
            'is_active' => false,
        ]);

        self::assertSame('Piña', $product->name);
        self::assertSame(
            ['id' => $this->kilogram, 'name' => 'Kilogramo', 'symbol' => 'kg', 'allows_decimals' => true],
            $product->unit,
        );
        self::assertTrue($product->isActive);
        self::assertSame(0, $product->productionCount);
        self::assertSame(self::NOW, $product->createdAt->getTimestamp());

        self::assertSame(
            [
                'id' => $product->id,
                'name' => 'Piña',
                'default_unit_id' => $this->kilogram,
                'is_active' => 1,
                'created_at' => self::NOW_TEXT,
                'updated_at' => self::NOW_TEXT,
            ],
            self::$tables->product($product->id),
        );
    }

    #[DataProvider('missingUnits')]
    public function testUnitMustExist(int $unitId): void
    {
        $id = self::$tables->insertProduct($this->kilogram);
        $before = self::$tables->product($id);

        self::assertInvalid(
            self::UNIT_NOT_ACTIVE,
            static fn () => self::service()->create(['name' => 'Otro', 'default_unit_id' => $unitId]),
        );
        self::assertInvalid(
            self::UNIT_NOT_ACTIVE,
            static fn () => self::service()->update($id, ['default_unit_id' => $unitId]),
        );
        self::assertSame($before, self::$tables->product($id));
        self::assertSame(1, self::countProducts());
    }

    /**
     * @return array<string, array{int}>
     */
    public static function missingUnits(): array
    {
        return ['missing' => [self::MISSING_ID], 'zero' => [0], 'negative' => [-1], 'huge' => [PHP_INT_MAX]];
    }

    public function testUnitMustBeActive(): void
    {
        $id = self::$tables->insertProduct($this->kilogram);
        $before = self::$tables->product($id);

        self::assertInvalid(
            self::UNIT_NOT_ACTIVE,
            fn () => self::service()->create(['name' => 'Otro', 'default_unit_id' => $this->box]),
        );
        self::assertInvalid(
            self::UNIT_NOT_ACTIVE,
            fn () => self::service()->update($id, ['default_unit_id' => $this->box]),
        );
        self::assertSame($before, self::$tables->product($id));
        self::assertSame(1, self::countProducts());
    }

    #[DataProvider('repeatedNames')]
    public function testRepeatedName(bool $isActive, string $name): void
    {
        self::$tables->insertProduct($this->kilogram, ['name' => 'Piña', 'is_active' => $isActive]);
        $id = self::$tables->insertProduct($this->kilogram, ['name' => 'Otro']);
        $before = self::$tables->product($id);

        self::assertInvalid(
            self::NAME_TAKEN,
            fn () => self::service()->create(['name' => $name, 'default_unit_id' => $this->kilogram]),
        );
        self::assertInvalid(self::NAME_TAKEN, static fn () => self::service()->update($id, ['name' => $name]));
        self::assertSame($before, self::$tables->product($id));
        self::assertSame(2, self::countProducts());
    }

    /**
     * @return array<string, array{bool, string}> Si el guardado está activo y el
     *     nombre que llega.
     */
    public static function repeatedNames(): array
    {
        return [
            'same' => [true, 'Piña'],
            'of an inactive product' => [false, 'Piña'],
            'other case' => [true, 'PIÑA'],
            'other accents' => [true, 'Píñá'],
            'with n' => [true, 'Pina'],
        ];
    }

    public function testRepeatedNameAndInactiveUnitTogether(): void
    {
        self::$tables->insertProduct($this->kilogram, ['name' => 'Piña']);
        $id = self::$tables->insertProduct($this->kilogram, ['name' => 'Otro']);
        $input = ['name' => 'Piña', 'default_unit_id' => $this->box];
        $fields = [...self::NAME_TAKEN, ...self::UNIT_NOT_ACTIVE];

        self::assertInvalid($fields, static fn () => self::service()->create($input));
        self::assertInvalid($fields, static fn () => self::service()->update($id, $input));
    }

    public function testShapeErrorsGoWithTheOthers(): void
    {
        self::$tables->insertProduct($this->kilogram, ['name' => 'Piña']);

        self::assertInvalid(
            [...self::NAME_TAKEN, 'default_unit_id' => 'Elija una unidad.'],
            static fn () => self::service()->create(['name' => 'Piña']),
        );
        self::assertInvalid(
            ['name' => 'Escriba el nombre.', ...self::UNIT_NOT_ACTIVE],
            fn () => self::service()->create(['default_unit_id' => $this->box]),
        );
    }

    public function testNameTakenJustBeforeSaving(): void
    {
        $id = self::$tables->insertProduct($this->kilogram, ['name' => 'Otro']);
        $before = self::$tables->product($id);

        self::assertInvalid(
            self::NAME_TAKEN,
            fn () => $this->serviceLosing('PIÑA')->create(['name' => 'Piña', 'default_unit_id' => $this->kilogram]),
        );
        self::assertInvalid(
            self::NAME_TAKEN,
            fn () => $this->serviceLosing('Mango')->update($id, ['name' => 'Mango']),
        );
        self::assertSame($before, self::$tables->product($id));
        // El de antes y los dos del otro pedido.
        self::assertSame(3, self::countProducts());
    }

    public function testUpdateSavesOnlyWhatArrived(): void
    {
        $id = self::$tables->insertProduct($this->kilogram);
        $before = self::$tables->product($id);

        $product = self::service()->update($id, ['default_unit_id' => $this->liter]);

        self::assertSame('Litro', $product->unit['name']);
        self::assertSame(
            [...$before, 'default_unit_id' => $this->liter, 'updated_at' => self::NOW_TEXT],
            self::$tables->product($id),
        );
    }

    public function testUpdateCanKeepItsOwnName(): void
    {
        $id = self::$tables->insertProduct($this->kilogram, ['name' => 'Piña']);

        self::assertSame('PIÑA', self::service()->update($id, ['name' => 'PIÑA'])->name);
    }

    /**
     * @param bool $sendsUnit Si el pedido repite la unidad que ya tiene.
     */
    #[DataProvider('withOrWithoutItsUnit')]
    public function testCannotReactivateWithInactiveUnit(bool $sendsUnit): void
    {
        $id = self::$tables->insertProduct($this->box, ['is_active' => false]);
        $before = self::$tables->product($id);
        $input = ['name' => 'Otro nombre', 'is_active' => true];

        // El nombre tampoco se guarda.
        $error = self::assertApiError(
            409,
            'unit_inactive',
            [],
            fn () => self::service()->update($id, $sendsUnit ? [...$input, 'default_unit_id' => $this->box] : $input),
        );

        self::assertSame(
            'La unidad de este producto está inactiva. Actívela o elija otra antes de activar el producto.',
            $error->getMessage(),
        );
        self::assertSame($before, self::$tables->product($id));
    }

    /**
     * @param bool $sendsUnit Si el pedido repite la unidad que ya tiene.
     */
    #[DataProvider('withOrWithoutItsUnit')]
    public function testInactiveProductWithInactiveUnitCanBeCorrected(bool $sendsUnit): void
    {
        $id = self::$tables->insertProduct($this->box, ['is_active' => false]);
        $input = ['name' => 'Corregido'];

        $product = self::service()->update($id, $sendsUnit ? [...$input, 'default_unit_id' => $this->box] : $input);

        self::assertSame('Corregido', $product->name);
        self::assertSame($this->box, $product->unit['id']);
        self::assertFalse($product->isActive);
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function withOrWithoutItsUnit(): array
    {
        return ['without the unit' => [false], 'with its own unit' => [true]];
    }

    public function testReactivatesWithActiveUnitInTheSameRequest(): void
    {
        $id = self::$tables->insertProduct($this->box, ['is_active' => false]);

        $product = self::service()->update($id, ['is_active' => true, 'default_unit_id' => $this->liter]);

        self::assertTrue($product->isActive);
        self::assertSame($this->liter, $product->unit['id']);
    }

    public function testDeactivatesAndReactivates(): void
    {
        $id = self::$tables->insertProduct($this->kilogram);

        self::assertFalse(self::service()->update($id, ['is_active' => false])->isActive);
        self::assertTrue(self::service()->update($id, ['is_active' => true])->isActive);
    }

    public function testInvalidDataGoesBeforeConflict(): void
    {
        self::$tables->insertProduct($this->kilogram, ['name' => 'Piña']);
        $id = self::$tables->insertProduct($this->box, ['is_active' => false]);

        self::assertInvalid(
            ['name' => 'Escriba el nombre.'],
            static fn () => self::service()->update($id, ['name' => '', 'is_active' => true]),
        );
        self::assertInvalid(
            self::NAME_TAKEN,
            static fn () => self::service()->update($id, ['name' => 'Piña', 'is_active' => true]),
        );
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('dataForMissingProduct')]
    public function testMissingProductGoesBeforeOtherErrors(array $input): void
    {
        self::assertApiError(404, 'not_found', [], static fn () => self::service()->update(self::MISSING_ID, $input));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function dataForMissingProduct(): array
    {
        return [
            'valid' => [['name' => 'Otro']],
            'nothing to change' => [[]],
            'invalid' => [['name' => '']],
            'missing unit' => [['default_unit_id' => self::MISSING_ID]],
        ];
    }

    public function testNothingToChange(): void
    {
        $id = self::$tables->insertProduct($this->kilogram);

        self::assertApiError(400, 'bad_request', [], static fn () => self::service()->update($id, ['otro' => 'x']));
    }

    public function testFind(): void
    {
        $id = self::$tables->insertProduct($this->box, ['is_active' => false]);

        $product = self::service()->find($id);

        self::assertSame('Producto de ejemplo', $product->name);
        self::assertSame(
            ['id' => $this->box, 'name' => 'Caja', 'symbol' => 'caja', 'allows_decimals' => false],
            $product->unit,
        );
        self::assertApiError(404, 'not_found', [], static fn () => self::service()->find(self::MISSING_ID));
    }

    public function testProductionCount(): void
    {
        $several = self::$tables->insertProduct($this->kilogram, ['name' => 'Con varias']);
        $one = self::$tables->insertProduct($this->kilogram, ['name' => 'Con una']);
        $none = self::$tables->insertProduct($this->kilogram, ['name' => 'Sin ninguna']);
        $this->insertProductions([$several, $several, $several, $one]);

        self::assertSame(3, self::service()->find($several)->productionCount);
        self::assertSame(1, self::service()->find($one)->productionCount);
        self::assertSame(0, self::service()->find($none)->productionCount);
        self::assertSame(3, self::service()->update($several, ['is_active' => false])->productionCount);
        self::assertSame(
            ['Con una' => 1, 'Con varias' => 3, 'Sin ninguna' => 0],
            array_column(self::service()->list()['products'], 'productionCount', 'name'),
        );
    }

    /**
     * @param array<string, string|null> $filters
     * @param list<string> $expected Los nombres, en orden.
     */
    #[DataProvider('filtersAndPages')]
    public function testList(array $filters, ?string $page, ?string $perPage, array $expected, int $total): void
    {
        // Van desordenados, para que el orden no salga bien por casualidad.
        self::$tables->insertProduct($this->kilogram, ['name' => 'Queso 100%']);
        self::$tables->insertProduct($this->box, ['name' => 'Mora_A', 'is_active' => false]);
        self::$tables->insertProduct($this->kilogram, ['name' => 'Árbol']);
        self::$tables->insertProduct($this->liter, ['name' => 'Leche']);

        $result = self::service()->list($filters, $page, $perPage);

        self::assertSame(
            $expected,
            array_map(static fn (Product $product): string => $product->name, $result['products']),
        );
        self::assertSame($total, $result['total']);
        self::assertSame((int) ($page ?? 1), $result['page']);
        self::assertSame((int) ($perPage ?? 50), $result['per_page']);
    }

    /**
     * @return array<string, array{array<string, string|null>, string|null, string|null, list<string>, int}>
     */
    public static function filtersAndPages(): array
    {
        $everything = ['Árbol', 'Leche', 'Mora_A', 'Queso 100%'];

        return [
            'none' => [[], null, null, $everything, 4],
            'empty' => [['is_active' => '', 'q' => ' '], null, null, $everything, 4],
            'active' => [['is_active' => 'true'], null, null, ['Árbol', 'Leche', 'Queso 100%'], 3],
            'inactive' => [['is_active' => 'false'], null, null, ['Mora_A'], 1],
            'q ignores case and accents' => [['q' => 'ARBOL'], null, null, ['Árbol'], 1],
            // Busca en el nombre del producto, no en el de su unidad.
            'q of a unit' => [['q' => 'Litro'], null, null, [], 0],
            // Como comodines, coincidirían con todos.
            'percent is text' => [['q' => '%'], null, null, ['Queso 100%'], 1],
            'underscore is text' => [['q' => '_'], null, null, ['Mora_A'], 1],
            'q and is_active' => [['q' => 'e', 'is_active' => 'true'], null, null, ['Leche', 'Queso 100%'], 2],
            'first page' => [[], '1', '3', ['Árbol', 'Leche', 'Mora_A'], 4],
            'last page' => [[], '2', '3', ['Queso 100%'], 4],
            'after last page' => [[], '3', '3', [], 4],
        ];
    }

    public function testListRejectsInvalidFilters(): void
    {
        self::assertInvalid(
            [
                'is_active' => 'Use true o false.',
                'q' => 'La búsqueda es muy larga. Use hasta 150 caracteres.',
                'page' => 'La página debe ser un número desde 1.',
            ],
            static fn () => self::service()->list(['is_active' => '1', 'q' => str_repeat('a', 151)], '0'),
        );
    }

    private static function service(): ProductService
    {
        return new ProductService(self::$connection, static fn (): int => self::NOW);
    }

    /**
     * Otro pedido toma el nombre justo antes. El servicio pide la hora después
     * de revisar el nombre y antes de escribir: ahí entra el otro, con su propia
     * conexión.
     *
     * Usa otra unidad porque la del primero está bloqueada: con la misma, la
     * clave foránea lo haría esperar hasta que la base cancele el pedido.
     */
    private function serviceLosing(string $name): ProductService
    {
        return new ProductService(self::$connection, function () use ($name): int {
            (new CatalogTables(TestDatabase::connect()))->insertProduct($this->liter, ['name' => $name]);

            return self::NOW;
        });
    }

    /**
     * @param list<int> $productIds Una producción por cada id.
     */
    private function insertProductions(array $productIds): void
    {
        $sectionId = self::$tables->insertSection();
        $userId = self::$users->insertUser();

        foreach ($productIds as $productId) {
            self::$productions->insertProduction([
                'product_id' => $productId,
                'section_id' => $sectionId,
                'unit_id' => $this->kilogram,
                'registered_by' => $userId,
                'processed_by' => $userId,
            ]);
        }
    }

    private static function countProducts(): int
    {
        return self::$connection->fetchOne('SELECT COUNT(*) AS total FROM products')['total'];
    }

    /**
     * @param array<string, string> $fields
     * @param callable(): mixed $action
     */
    private static function assertInvalid(array $fields, callable $action): void
    {
        self::assertApiError(422, 'validation_failed', $fields, $action);
    }

    /**
     * @param array<string, string> $fields
     * @param callable(): mixed $action
     */
    private static function assertApiError(int $status, string $code, array $fields, callable $action): ApiError
    {
        try {
            $action();
        } catch (ApiError $error) {
            self::assertSame($status, $error->status());
            self::assertSame($code, $error->errorCode());
            // Sin exigir el orden: en JSON no significa nada.
            self::assertEquals($fields, $error->fields());

            return $error;
        }

        self::fail('Se esperaba un ApiError.');
    }
}
