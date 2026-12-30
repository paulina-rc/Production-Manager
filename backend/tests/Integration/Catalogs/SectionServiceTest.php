<?php

// Comprueba las reglas de las secciones: repetidas, curso lectivo y lista.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Catalogs;

use App\Catalogs\Section;
use App\Catalogs\SectionService;
use App\Database\Connection;
use App\Http\ApiError;
use App\Tests\Support\AuthTables;
use App\Tests\Support\CatalogTables;
use App\Tests\Support\ProductionTables;
use App\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SectionServiceTest extends TestCase
{
    /** 2027-01-15 08:00:00 UTC. */
    private const NOW = 1_800_000_000;
    private const NOW_TEXT = '2027-01-15 08:00:00';
    private const MISSING_ID = 999;

    private const NAME_TAKEN = ['name' => 'Ya existe esa sección en ese curso lectivo.'];

    private static Connection $connection;
    private static CatalogTables $tables;
    private static AuthTables $users;
    private static ProductionTables $productions;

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
    }

    protected function tearDown(): void
    {
        self::$productions->drop();
        self::$tables->drop();
        self::$users->drop();
    }

    public function testCreate(): void
    {
        $section = self::service()->create(['name' => ' 10-3 ', 'school_year' => 2027, 'is_active' => false]);

        self::assertSame('10-3', $section->name);
        self::assertSame(2027, $section->schoolYear);
        self::assertTrue($section->isActive);
        self::assertSame(0, $section->productionCount);
        self::assertSame(self::NOW, $section->createdAt->getTimestamp());

        self::assertSame(
            [
                'id' => $section->id,
                'name' => '10-3',
                'school_year' => 2027,
                'is_active' => 1,
                'created_at' => self::NOW_TEXT,
                'updated_at' => self::NOW_TEXT,
            ],
            self::$tables->section($section->id),
        );
    }

    public function testSameSectionInAnotherYear(): void
    {
        self::$tables->insertSection(['school_year' => 2026]);

        $section = self::service()->create(['name' => '10-1', 'school_year' => 2027]);

        self::assertSame(2027, $section->schoolYear);
        self::assertSame(2, self::countSections());
    }

    #[DataProvider('states')]
    public function testRepeatedSection(bool $isActive): void
    {
        self::$tables->insertSection(['is_active' => $isActive]);
        $id = self::$tables->insertSection(['name' => '10-2']);
        $before = self::$tables->section($id);

        self::assertInvalid(
            self::NAME_TAKEN,
            static fn () => self::service()->create(['name' => '10-1', 'school_year' => 2027]),
        );
        // El año del pedido se ignora: se compara con el que ya tiene.
        self::assertInvalid(
            self::NAME_TAKEN,
            static fn () => self::service()->update($id, ['name' => '10-1', 'school_year' => 2026]),
        );
        self::assertSame($before, self::$tables->section($id));
        self::assertSame(2, self::countSections());
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function states(): array
    {
        return ['active' => [true], 'inactive' => [false]];
    }

    public function testRepeatedSectionIgnoresCase(): void
    {
        self::$tables->insertSection(['name' => '7-A']);

        self::assertInvalid(
            self::NAME_TAKEN,
            static fn () => self::service()->create(['name' => '7-a', 'school_year' => 2027]),
        );
        self::assertSame(1, self::countSections());
    }

    public function testLeadingZeroIsAnotherSection(): void
    {
        self::$tables->insertSection(['name' => '10-3']);

        self::assertSame('10-03', self::service()->create(['name' => '10-03', 'school_year' => 2027])->name);
        self::assertSame(2, self::countSections());
    }

    public function testErrorsGoTogether(): void
    {
        self::$tables->insertSection();
        $id = self::$tables->insertSection(['name' => '10-2']);

        self::assertInvalid(
            ['name' => 'Escriba la sección.', 'school_year' => 'Escriba el curso lectivo.'],
            static fn () => self::service()->create([]),
        );
        self::assertInvalid(
            [...self::NAME_TAKEN, 'is_active' => 'Indique si la sección está activa.'],
            static fn () => self::service()->update($id, ['name' => '10-1', 'is_active' => 'no']),
        );
    }

    public function testSectionTakenJustBeforeCreating(): void
    {
        // La primera hora que pide es para revisar el curso lectivo.
        self::assertInvalid(
            self::NAME_TAKEN,
            static fn () => self::serviceLosing('10-1', 2)->create(['name' => '10-1', 'school_year' => 2027]),
        );
        // Solo quedó la del otro pedido.
        self::assertSame(1, self::countSections());
    }

    public function testSectionTakenJustBeforeUpdating(): void
    {
        $id = self::$tables->insertSection(['name' => '10-2']);
        $before = self::$tables->section($id);

        self::assertInvalid(
            self::NAME_TAKEN,
            static fn () => self::serviceLosing('10-1', 1)->update($id, ['name' => '10-1']),
        );
        self::assertSame($before, self::$tables->section($id));
        self::assertSame(2, self::countSections());
    }

    /**
     * El curso lectivo ya no se podría usar al crear, pero al corregir el nombre
     * no se revisa.
     */
    public function testUpdateKeepsSchoolYear(): void
    {
        $id = self::$tables->insertSection(['school_year' => 2020]);
        $before = self::$tables->section($id);

        $section = self::service()->update($id, ['name' => '10-2', 'school_year' => 2027]);

        self::assertSame(2020, $section->schoolYear);
        self::assertSame(
            [...$before, 'name' => '10-2', 'updated_at' => self::NOW_TEXT],
            self::$tables->section($id),
        );
    }

    public function testDeactivatesAndReactivatesKeepingItsName(): void
    {
        $id = self::$tables->insertSection();

        self::assertFalse(self::service()->update($id, ['name' => '10-1', 'is_active' => false])->isActive);
        self::assertTrue(self::service()->update($id, ['is_active' => true])->isActive);
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('dataForMissingSection')]
    public function testMissingSectionGoesBeforeOtherErrors(array $input): void
    {
        self::assertApiError(404, 'not_found', [], static fn () => self::service()->update(self::MISSING_ID, $input));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function dataForMissingSection(): array
    {
        return [
            'valid' => [['name' => '10-2']],
            'nothing to change' => [[]],
            'invalid' => [['name' => '']],
        ];
    }

    public function testNothingToChange(): void
    {
        $id = self::$tables->insertSection();

        self::assertApiError(
            400,
            'bad_request',
            [],
            static fn () => self::service()->update($id, ['school_year' => 2026]),
        );
    }

    public function testFind(): void
    {
        $id = self::$tables->insertSection(['is_active' => false]);

        self::assertSame('10-1', self::service()->find($id)->name);
        self::assertApiError(404, 'not_found', [], static fn () => self::service()->find(self::MISSING_ID));
    }

    public function testProductionCount(): void
    {
        $several = self::$tables->insertSection(['name' => '10-1']);
        // El mismo nombre en otro año es otra sección.
        $one = self::$tables->insertSection(['name' => '10-1', 'school_year' => 2026]);
        $none = self::$tables->insertSection(['name' => '10-2']);
        self::insertProductions([$several, $several, $several, $one]);

        self::assertSame(3, self::service()->find($several)->productionCount);
        self::assertSame(1, self::service()->find($one)->productionCount);
        self::assertSame(0, self::service()->find($none)->productionCount);
        self::assertSame(3, self::service()->update($several, ['is_active' => false])->productionCount);
        self::assertSame(
            [$several => 3, $none => 0, $one => 1],
            array_column(self::service()->list()['sections'], 'productionCount', 'id'),
        );
    }

    /**
     * @param array<string, string|null> $filters
     * @param list<string> $expected El curso lectivo y el nombre, en orden.
     */
    #[DataProvider('filtersAndPages')]
    public function testList(array $filters, ?string $page, ?string $perPage, array $expected, int $total): void
    {
        // Van desordenadas, para que el orden no salga bien por casualidad.
        self::$tables->insertSection(['name' => '11-1']);
        self::$tables->insertSection(['name' => '10-10']);
        self::$tables->insertSection(['name' => '10-1', 'school_year' => 2026]);
        self::$tables->insertSection(['name' => '10-2', 'is_active' => false]);

        $result = self::service()->list($filters, $page, $perPage);

        self::assertSame(
            $expected,
            array_map(
                static fn (Section $section): string => "{$section->schoolYear} {$section->name}",
                $result['sections'],
            ),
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
        $everything = ['2027 10-2', '2027 10-10', '2027 11-1', '2026 10-1'];

        return [
            'none' => [[], null, null, $everything, 4],
            'empty' => [['school_year' => '', 'is_active' => ''], null, null, $everything, 4],
            'q is ignored' => [['q' => str_repeat('a', 151)], null, null, $everything, 4],
            'school_year' => [['school_year' => '2026'], null, null, ['2026 10-1'], 1],
            'school_year without sections' => [['school_year' => '1999'], null, null, [], 0],
            'active' => [['is_active' => 'true'], null, null, ['2027 10-10', '2027 11-1', '2026 10-1'], 3],
            'both' => [['school_year' => '2027', 'is_active' => 'false'], null, null, ['2027 10-2'], 1],
            'first page' => [[], '1', '3', ['2027 10-2', '2027 10-10', '2027 11-1'], 4],
            'last page' => [[], '2', '3', ['2026 10-1'], 4],
            'after last page' => [[], '3', '3', [], 4],
        ];
    }

    public function testListOrdersNumbersBeforeWords(): void
    {
        // Van desordenadas, para que el orden no salga bien por casualidad.
        foreach (['Taller', '10-10', '7-1', '11-C', '7-B', '9 A', '10-2', '7-A'] as $name) {
            self::$tables->insertSection(['name' => $name]);
        }

        self::assertSame(
            ['7-A', '7-B', '7-1', '9 A', '10-2', '10-10', '11-C', 'Taller'],
            array_map(static fn (Section $section): string => $section->name, self::service()->list()['sections']),
        );
    }

    #[DataProvider('invalidYears')]
    public function testListRejectsInvalidYear(string $year): void
    {
        self::assertInvalid(
            ['school_year' => 'Escriba un año, como 2026.'],
            static fn () => self::service()->list(['school_year' => $year]),
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidYears(): array
    {
        return [
            'text' => ['otro'],
            'three digits' => ['202'],
            'five digits' => ['20270'],
            'negative' => ['-202'],
            'line break at the end' => ["2027\n"],
        ];
    }

    public function testListRejectsAllInvalidFiltersTogether(): void
    {
        self::assertInvalid(
            [
                'school_year' => 'Escriba un año, como 2026.',
                'is_active' => 'Use true o false.',
                'page' => 'La página debe ser un número desde 1.',
                'per_page' => 'Use un número de 1 a 100.',
            ],
            static fn () => self::service()->list(['school_year' => 'x', 'is_active' => '1'], '0', '101'),
        );
    }

    private static function service(): SectionService
    {
        return new SectionService(self::$connection, static fn (): int => self::NOW);
    }

    /**
     * Otro pedido crea la sección justo antes. El servicio pide la hora después
     * de buscar repetidas y antes de escribir: ahí entra el otro, con su propia
     * conexión.
     *
     * @param int $call Cuál de las veces que pide la hora es la de guardar.
     */
    private static function serviceLosing(string $name, int $call): SectionService
    {
        return new SectionService(self::$connection, static function () use ($name, &$call): int {
            if (--$call === 0) {
                (new CatalogTables(TestDatabase::connect()))->insertSection(['name' => $name]);
            }

            return self::NOW;
        });
    }

    /**
     * @param list<int> $sectionIds Una producción por cada id.
     */
    private static function insertProductions(array $sectionIds): void
    {
        $unitId = self::$tables->insertUnit();
        $productId = self::$tables->insertProduct($unitId);
        $userId = self::$users->insertUser();

        foreach ($sectionIds as $sectionId) {
            self::$productions->insertProduction([
                'product_id' => $productId,
                'section_id' => $sectionId,
                'unit_id' => $unitId,
                'registered_by' => $userId,
                'processed_by' => $userId,
            ]);
        }
    }

    private static function countSections(): int
    {
        return self::$connection->fetchOne('SELECT COUNT(*) AS total FROM sections')['total'];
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
    private static function assertApiError(int $status, string $code, array $fields, callable $action): void
    {
        try {
            $action();
        } catch (ApiError $error) {
            self::assertSame($status, $error->status());
            self::assertSame($code, $error->errorCode());
            // Sin exigir el orden: en JSON no significa nada.
            self::assertEquals($fields, $error->fields());

            return;
        }

        self::fail('Se esperaba un ApiError.');
    }
}
