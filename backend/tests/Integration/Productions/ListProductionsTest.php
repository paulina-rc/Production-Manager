<?php

// Comprueba los filtros, el orden y las páginas al listar las producciones.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php. Los valores
// que no se aceptan están en Unit/Productions/ProductionFiltersTest.php.

declare(strict_types=1);

namespace App\Tests\Integration\Productions;

use App\Database\Connection;
use App\Http\ApiError;
use App\Productions\Production;
use App\Productions\ProductionService;
use App\Tests\Support\AuthTables;
use App\Tests\Support\CatalogTables;
use App\Tests\Support\ProductionTables;
use App\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Las tablas empiezan vacías, así que los ids de cada una son 1 y 2.
 */
final class ListProductionsTest extends TestCase
{
    private const ANA = '1';
    private const LUIS = '2';

    /** Las cuatro, en el orden en que deben salir. */
    private const ALL = ['miércoles', 'martes, editada', 'martes', 'lunes'];

    private static Connection $connection;
    private static AuthTables $users;
    private static CatalogTables $catalogs;
    private static ProductionTables $tables;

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
    }

    protected function tearDown(): void
    {
        self::$tables->drop();
        self::$catalogs->drop();
        self::$users->drop();
    }

    /**
     * @param array<string, string|null> $filters
     * @param list<string> $expected
     */
    #[DataProvider('filters')]
    public function testFilters(array $filters, array $expected): void
    {
        self::insertSamples();

        $result = self::service()->list($filters);

        self::assertSame($expected, self::names($result['productions']));
        self::assertSame(count($expected), $result['total']);
    }

    /**
     * @return array<string, array{array<string, string|null>, list<string>}>
     */
    public static function filters(): array
    {
        return [
            'none' => [[], self::ALL],
            'empty' => [['date_from' => '', 'product_id' => '', 'status' => '', 'person_id' => null], self::ALL],
            'from a day' => [['date_from' => '2027-01-12'], ['miércoles', 'martes, editada', 'martes']],
            'until a day' => [['date_to' => '2027-01-12'], ['martes, editada', 'martes', 'lunes']],
            'only a day' => [
                ['date_from' => '2027-01-12', 'date_to' => '2027-01-12'],
                ['martes, editada', 'martes'],
            ],
            // Domingo y sábado.
            'from and until weekend days' => [['date_from' => '2027-01-10', 'date_to' => '2027-01-16'], self::ALL],
            'days without productions' => [['date_from' => '2027-01-14'], []],
            'product' => [['product_id' => '1'], ['martes, editada', 'lunes']],
            'section' => [['section_id' => '1'], ['martes', 'lunes']],
            'edited' => [['status' => 'edited'], ['martes, editada']],
            'registered' => [['status' => 'registered'], ['miércoles', 'martes', 'lunes']],
            // Una la registró, otra la procesó y en la del lunes hizo las dos
            // cosas.
            'person' => [['person_id' => self::ANA], ['martes, editada', 'martes', 'lunes']],
            'other person' => [['person_id' => self::LUIS], ['miércoles', 'martes, editada', 'martes']],
            'missing product' => [['product_id' => '999'], []],
            'missing section' => [['section_id' => '999'], []],
            'missing person' => [['person_id' => '999'], []],
            'huge id' => [['product_id' => '99999999999999999999'], []],
            // Si el OR de la persona no fuera entre paréntesis, saldría otra.
            'person and product' => [['person_id' => self::ANA, 'product_id' => '2'], ['martes']],
            'all together' => [
                [
                    'date_from' => '2027-01-11',
                    'date_to' => '2027-01-12',
                    'product_id' => '1',
                    'section_id' => '2',
                    'status' => 'edited',
                    'person_id' => self::LUIS,
                ],
                ['martes, editada'],
            ],
            'all together without matches' => [
                ['product_id' => '1', 'section_id' => '2', 'status' => 'registered'],
                [],
            ],
        ];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('pages')]
    public function testPages(?string $page, ?string $perPage, array $expected, int $pageNumber, int $perPageNumber): void
    {
        self::insertSamples();

        $result = self::service()->list([], $page, $perPage);

        self::assertSame($expected, self::names($result['productions']));
        self::assertSame($pageNumber, $result['page']);
        self::assertSame($perPageNumber, $result['per_page']);
        // El total no depende de la página.
        self::assertSame(4, $result['total']);
    }

    /**
     * @return array<string, array{string|null, string|null, list<string>, int, int}>
     */
    public static function pages(): array
    {
        return [
            'default' => [null, null, self::ALL, 1, 50],
            // Las dos del martes quedan en páginas distintas.
            'first' => ['1', '2', ['miércoles', 'martes, editada'], 1, 2],
            'last' => ['2', '2', ['martes', 'lunes'], 2, 2],
            'after last' => ['3', '2', [], 3, 2],
            // Pasa de la última, aunque la posición no quepa en un entero.
            'huge' => [(string) PHP_INT_MAX, '100', [], PHP_INT_MAX, 100],
        ];
    }

    public function testTotalCountsOnlyFiltered(): void
    {
        self::insertSamples();

        $result = self::service()->list(['person_id' => self::ANA, 'date_to' => '2027-01-12'], '2', '2');

        self::assertSame(['lunes'], self::names($result['productions']));
        self::assertSame(3, $result['total']);
    }

    public function testListsTheSameDataAsFind(): void
    {
        self::insertSamples();

        foreach (self::service()->list()['productions'] as $production) {
            self::assertEquals(self::service()->find($production->id), $production);
        }
    }

    public function testEmptyTable(): void
    {
        self::assertSame(
            ['productions' => [], 'total' => 0, 'page' => 1, 'per_page' => 50],
            self::service()->list(),
        );
    }

    public function testInvalidFilters(): void
    {
        try {
            self::service()->list(['status' => 'x'], '0');
        } catch (ApiError $error) {
            self::assertSame(422, $error->status());
            self::assertSame(
                ['status' => 'Elija un estado válido.', 'page' => 'La página debe ser un número desde 1.'],
                $error->fields(),
            );

            return;
        }

        self::fail('Se esperaba un ApiError.');
    }

    /**
     * Van desordenadas, para que el orden no salga bien por casualidad.
     */
    private static function insertSamples(): void
    {
        $ana = self::$users->insertUser();
        $luis = self::$users->insertUser(['full_name' => 'Luis Vega', 'email' => 'luis@example.com']);
        self::assertSame([self::ANA, self::LUIS], [(string) $ana, (string) $luis]);
        $unit = self::$catalogs->insertUnit();
        $products = [
            self::$catalogs->insertProduct($unit),
            self::$catalogs->insertProduct($unit, ['name' => 'Otro producto']),
        ];
        $sections = [self::$catalogs->insertSection(), self::$catalogs->insertSection(['name' => '10-2'])];

        $insert = static fn (string $name, string $date, int $product, int $section, int $by, int $processor): int
            => self::$tables->insertProduction([
                'raw_materials' => $name,
                'production_date' => $date,
                'product_id' => $product,
                'section_id' => $section,
                'unit_id' => $unit,
                'registered_by' => $by,
                'processed_by' => $processor,
            ]);

        $wednesday = $insert('miércoles', '2027-01-13', $products[1], $sections[1], $luis, $luis);
        $insert('lunes', '2027-01-11', $products[0], $sections[0], $ana, $ana);
        $insert('martes', '2027-01-12', $products[1], $sections[0], $ana, $luis);
        $edited = $insert('martes, editada', '2027-01-12', $products[0], $sections[1], $luis, $ana);

        // Haberla registrado no la hace editada.
        self::$tables->insertChange($wednesday, $luis, 'create');
        // Con dos ediciones, debe salir una sola vez.
        self::$tables->insertChange($edited, $luis, 'update');
        self::$tables->insertChange($edited, $ana, 'update');
    }

    /**
     * @param list<Production> $productions
     * @return list<string> La materia prima, que en estos datos dice cuál es.
     */
    private static function names(array $productions): array
    {
        return array_map(static fn (Production $production): string => $production->rawMaterials, $productions);
    }

    private static function service(): ProductionService
    {
        return new ProductionService(self::$connection);
    }
}
