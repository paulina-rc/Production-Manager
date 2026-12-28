<?php

// Comprueba las reglas de las unidades: repetidos, desactivación y lista.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Catalogs;

use App\Catalogs\Unit;
use App\Catalogs\UnitService;
use App\Database\Connection;
use App\Http\ApiError;
use App\Tests\Support\CatalogTables;
use App\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UnitServiceTest extends TestCase
{
    /** 2027-01-15 08:00:00 UTC. */
    private const NOW = 1_800_000_000;
    private const NOW_TEXT = '2027-01-15 08:00:00';
    private const MISSING_ID = 999;

    private const INPUT = ['name' => 'Kilogramo', 'symbol' => 'kg', 'allows_decimals' => true];

    private const NAME_TAKEN = ['name' => 'Ya hay una unidad con ese nombre.'];
    private const SYMBOL_TAKEN = ['symbol' => 'Ya hay una unidad con esa abreviatura.'];

    private static Connection $connection;
    private static CatalogTables $tables;

    public static function setUpBeforeClass(): void
    {
        self::$connection = TestDatabase::connect();
        self::$tables = new CatalogTables(self::$connection);
    }

    protected function setUp(): void
    {
        self::$tables->create();
    }

    protected function tearDown(): void
    {
        self::$tables->drop();
    }

    public function testCreate(): void
    {
        $unit = self::service()->create([...self::INPUT, 'name' => ' Piña ', 'is_active' => false]);

        self::assertSame('Piña', $unit->name);
        self::assertSame('kg', $unit->symbol);
        self::assertTrue($unit->allowsDecimals);
        self::assertTrue($unit->isActive);
        self::assertSame(0, $unit->productCount);
        self::assertSame(self::NOW, $unit->createdAt->getTimestamp());

        self::assertSame(
            [
                'id' => $unit->id,
                'name' => 'Piña',
                'symbol' => 'kg',
                'allows_decimals' => 1,
                'is_active' => 1,
                'created_at' => self::NOW_TEXT,
                'updated_at' => self::NOW_TEXT,
            ],
            self::$tables->unit($unit->id),
        );
    }

    /**
     * @param array<string, bool|string> $saved
     * @param array<string, mixed> $input
     * @param array<string, string> $fields
     */
    #[DataProvider('repeatedValues')]
    public function testRepeatedValuesOnCreate(array $saved, array $input, array $fields): void
    {
        self::$tables->insertUnit($saved);

        self::assertInvalid($fields, static fn () => self::service()->create([...self::INPUT, ...$input]));
        self::assertSame(1, self::countUnits());
    }

    /**
     * @param array<string, bool|string> $saved
     * @param array<string, mixed> $input
     * @param array<string, string> $fields
     */
    #[DataProvider('repeatedValues')]
    public function testRepeatedValuesOnUpdate(array $saved, array $input, array $fields): void
    {
        self::$tables->insertUnit($saved);
        $id = self::$tables->insertUnit(['name' => 'Otra', 'symbol' => 'otra']);
        $before = self::$tables->unit($id);

        self::assertInvalid($fields, static fn () => self::service()->update($id, $input));
        self::assertSame($before, self::$tables->unit($id));
    }

    /**
     * @return array<string, array{array<string, bool|string>, array<string, mixed>, array<string, string>}>
     */
    public static function repeatedValues(): array
    {
        $saved = ['name' => 'Piña', 'symbol' => 'pñ'];
        $newSymbol = ['symbol' => 'x'];
        $newName = ['name' => 'Nueva'];

        return [
            'name' => [$saved, ['name' => 'Piña', ...$newSymbol], self::NAME_TAKEN],
            'name in other case' => [$saved, ['name' => 'PIÑA', ...$newSymbol], self::NAME_TAKEN],
            'name with other accents' => [$saved, ['name' => 'Píñá', ...$newSymbol], self::NAME_TAKEN],
            'name with n' => [$saved, ['name' => 'Pina', ...$newSymbol], self::NAME_TAKEN],
            'name with spaces around' => [$saved, ['name' => ' Piña ', ...$newSymbol], self::NAME_TAKEN],
            'name of an inactive unit' => [
                [...$saved, 'is_active' => false],
                ['name' => 'Piña', ...$newSymbol],
                self::NAME_TAKEN,
            ],
            'symbol' => [$saved, [...$newName, 'symbol' => 'PN'], self::SYMBOL_TAKEN],
            'both' => [$saved, ['name' => 'Piña', 'symbol' => 'pñ'], [...self::NAME_TAKEN, ...self::SYMBOL_TAKEN]],
            // El 422 de ejemplo del contrato.
            'repeated name and empty symbol' => [
                $saved,
                ['name' => 'Piña', 'symbol' => ''],
                [...self::NAME_TAKEN, 'symbol' => 'Escriba la abreviatura.'],
            ],
            'empty name and repeated symbol' => [
                $saved,
                ['name' => '', 'symbol' => 'pñ'],
                ['name' => 'Escriba el nombre.', ...self::SYMBOL_TAKEN],
            ],
        ];
    }

    /**
     * @param array<string, string> $taken Lo que toma el otro pedido.
     * @param array<string, string> $fields
     */
    #[DataProvider('valuesTakenJustBefore')]
    public function testValueTakenJustBeforeCreating(array $taken, array $fields): void
    {
        self::assertInvalid($fields, static fn () => self::serviceLosing($taken)->create(self::INPUT));
        // Solo quedó la del otro pedido.
        self::assertSame(1, self::countUnits());
    }

    /**
     * @param array<string, string> $taken Lo que toma el otro pedido.
     * @param array<string, string> $fields
     */
    #[DataProvider('valuesTakenJustBefore')]
    public function testValueTakenJustBeforeUpdating(array $taken, array $fields): void
    {
        $id = self::$tables->insertUnit(['name' => 'Gramo', 'symbol' => 'g']);
        $before = self::$tables->unit($id);

        self::assertInvalid($fields, static fn () => self::serviceLosing($taken)->update($id, self::INPUT));
        self::assertSame($before, self::$tables->unit($id));
    }

    /**
     * @return array<string, array{array<string, string>, array<string, string>}>
     */
    public static function valuesTakenJustBefore(): array
    {
        return [
            'name' => [['name' => 'KILOGRAMO', 'symbol' => 'x'], self::NAME_TAKEN],
            'symbol' => [['name' => 'Otra', 'symbol' => 'KG'], self::SYMBOL_TAKEN],
        ];
    }

    public function testUpdateSavesOnlyWhatArrived(): void
    {
        $id = self::$tables->insertUnit();
        $before = self::$tables->unit($id);

        $unit = self::service()->update($id, ['allows_decimals' => false]);

        self::assertFalse($unit->allowsDecimals);
        self::assertSame(
            [...$before, 'allows_decimals' => 0, 'updated_at' => self::NOW_TEXT],
            self::$tables->unit($id),
        );
    }

    public function testUpdateCanKeepItsOwnValues(): void
    {
        $id = self::$tables->insertUnit();

        $unit = self::service()->update($id, ['name' => 'KILOGRAMO', 'symbol' => 'kg']);

        self::assertSame('KILOGRAMO', $unit->name);
        self::assertSame('kg', $unit->symbol);
    }

    public function testCannotDeactivateWithActiveProducts(): void
    {
        $id = self::$tables->insertUnit();
        self::$tables->insertProduct($id);
        $before = self::$tables->unit($id);

        // El nombre tampoco se guarda.
        $error = self::assertApiError(
            409,
            'unit_in_use',
            [],
            static fn () => self::service()->update($id, ['name' => 'Kilo', 'is_active' => false]),
        );

        self::assertSame(
            'Hay productos activos que usan esta unidad. Cámbieles la unidad o desactívelos antes de desactivarla.',
            $error->getMessage(),
        );
        self::assertSame($before, self::$tables->unit($id));
    }

    public function testCanEditWithActiveProducts(): void
    {
        $id = self::$tables->insertUnit();
        self::$tables->insertProduct($id);

        $unit = self::service()->update($id, ['name' => 'Kilo', 'is_active' => true]);

        self::assertSame('Kilo', $unit->name);
        self::assertTrue($unit->isActive);
    }

    public function testDeactivatesWithoutActiveProductsAndReactivates(): void
    {
        $id = self::$tables->insertUnit();
        self::$tables->insertProduct($id, ['is_active' => false]);
        // El de otra unidad no la detiene.
        self::$tables->insertProduct(
            self::$tables->insertUnit(['name' => 'Gramo', 'symbol' => 'g']),
            ['name' => 'Otro producto'],
        );

        $unit = self::service()->update($id, ['is_active' => false]);

        self::assertFalse($unit->isActive);
        self::assertSame(1, $unit->productCount);
        self::assertTrue(self::service()->update($id, ['is_active' => true])->isActive);
    }

    public function testDeactivatingAnInactiveUnitSucceeds(): void
    {
        $id = self::$tables->insertUnit(['is_active' => false]);
        // No debería pasar, pero muestra que solo cuenta el paso de activa a
        // inactiva.
        self::$tables->insertProduct($id);

        self::assertFalse(self::service()->update($id, ['is_active' => false])->isActive);
    }

    public function testInvalidDataGoesBeforeConflict(): void
    {
        $id = self::$tables->insertUnit();
        self::$tables->insertProduct($id);

        self::assertInvalid(
            ['name' => 'Escriba el nombre.'],
            static fn () => self::service()->update($id, ['name' => '', 'is_active' => false]),
        );
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('dataForMissingUnit')]
    public function testMissingUnitGoesBeforeOtherErrors(array $input): void
    {
        self::assertApiError(404, 'not_found', [], static fn () => self::service()->update(self::MISSING_ID, $input));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function dataForMissingUnit(): array
    {
        return [
            'valid' => [['name' => 'Gramo']],
            'nothing to change' => [[]],
            'invalid' => [['name' => '']],
        ];
    }

    public function testNothingToChange(): void
    {
        $id = self::$tables->insertUnit();

        self::assertApiError(400, 'bad_request', [], static fn () => self::service()->update($id, ['otro' => 'x']));
    }

    public function testFind(): void
    {
        $id = self::$tables->insertUnit(['is_active' => false]);

        self::assertSame('Kilogramo', self::service()->find($id)->name);
        self::assertApiError(404, 'not_found', [], static fn () => self::service()->find(self::MISSING_ID));
    }

    public function testListSortsAndCountsProducts(): void
    {
        self::insertSamples();

        // q no es un filtro de las unidades: se ignora, aunque sea muy largo.
        $result = self::service()->list(['q' => str_repeat('a', 151)]);

        self::assertSame(
            ['Árbol' => 0, 'Gramo' => 2, 'Kilogramo' => 1, 'Litro' => 0],
            array_column(
                array_map(static fn (Unit $unit): array => [$unit->name, $unit->productCount], $result['units']),
                1,
                0,
            ),
        );
        self::assertSame([4, 1, 50], [$result['total'], $result['page'], $result['per_page']]);
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('filtersAndPages')]
    public function testListFiltersAndPages(
        ?string $isActive,
        ?string $page,
        ?string $perPage,
        array $expected,
        int $total,
    ): void {
        self::insertSamples();

        $result = self::service()->list(['is_active' => $isActive], $page, $perPage);

        self::assertSame($expected, array_map(static fn (Unit $unit): string => $unit->name, $result['units']));
        self::assertSame($total, $result['total']);
    }

    /**
     * @return array<string, array{string|null, string|null, string|null, list<string>, int}>
     */
    public static function filtersAndPages(): array
    {
        return [
            'active' => ['true', null, null, ['Árbol', 'Gramo', 'Kilogramo'], 3],
            'inactive' => ['false', null, null, ['Litro'], 1],
            'first page' => [null, '1', '3', ['Árbol', 'Gramo', 'Kilogramo'], 4],
            'last page' => [null, '2', '3', ['Litro'], 4],
            'filter and page' => ['true', '2', '2', ['Kilogramo'], 3],
            'after last page' => [null, (string) PHP_INT_MAX, '100', [], 4],
        ];
    }

    public function testListRejectsInvalidFilters(): void
    {
        self::assertInvalid(
            ['is_active' => 'Use true o false.', 'per_page' => 'Use un número de 1 a 100.'],
            static fn () => self::service()->list(['is_active' => '1'], null, '101'),
        );
    }

    private static function service(): UnitService
    {
        return new UnitService(self::$connection, static fn (): int => self::NOW);
    }

    /**
     * Otro pedido guarda una unidad justo antes. El servicio pide la hora
     * después de buscar repetidos y antes de escribir: ahí entra el otro, con su
     * propia conexión.
     *
     * @param array<string, string> $taken
     */
    private static function serviceLosing(array $taken): UnitService
    {
        return new UnitService(self::$connection, static function () use ($taken): int {
            (new CatalogTables(TestDatabase::connect()))->insertUnit($taken);

            return self::NOW;
        });
    }

    /**
     * Van desordenadas, para que el orden no salga bien por casualidad.
     */
    private static function insertSamples(): void
    {
        self::$tables->insertUnit(['name' => 'Litro', 'symbol' => 'L', 'is_active' => false]);
        $kilogram = self::$tables->insertUnit();
        self::$tables->insertUnit(['name' => 'Árbol', 'symbol' => 'árbol']);
        $gram = self::$tables->insertUnit(['name' => 'Gramo', 'symbol' => 'g']);

        self::$tables->insertProduct($gram, ['name' => 'Uno']);
        self::$tables->insertProduct($gram, ['name' => 'Dos', 'is_active' => false]);
        self::$tables->insertProduct($kilogram, ['name' => 'Tres']);
    }

    private static function countUnits(): int
    {
        return self::$connection->fetchOne('SELECT COUNT(*) AS total FROM units')['total'];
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
