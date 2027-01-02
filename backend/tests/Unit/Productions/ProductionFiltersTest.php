<?php

// Comprueba qué filtros de la lista de producciones se aceptan y qué mensaje
// lleva cada error.

declare(strict_types=1);

namespace App\Tests\Unit\Productions;

use App\Http\ApiError;
use App\Productions\ProductionFilters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProductionFiltersTest extends TestCase
{
    private const NAMES = ['date_from', 'date_to', 'product_id', 'section_id', 'status', 'person_id'];

    private const BAD_DATE = 'La fecha no es válida.';
    private const BAD_ORDER = ['date_from' => 'La fecha inicial no puede ser posterior a la final.'];
    private const BAD_PRODUCT = ['product_id' => 'Elija un producto válido.'];
    private const BAD_SECTION = ['section_id' => 'Elija una sección válida.'];
    private const BAD_STATUS = ['status' => 'Elija un estado válido.'];
    private const BAD_PERSON = ['person_id' => 'Elija una persona válida.'];

    /**
     * @param array<string, string|null> $filters
     */
    #[DataProvider('noFilters')]
    public function testWithoutFilters(array $filters): void
    {
        self::assertSame(
            [
                'dateFrom' => null,
                'dateTo' => null,
                'productId' => null,
                'sectionId' => null,
                'status' => null,
                'personId' => null,
                'page' => 1,
                'perPage' => 50,
            ],
            get_object_vars(ProductionFilters::fromQuery($filters, null, null)),
        );
    }

    /**
     * @return array<string, array{array<string, string|null>}>
     */
    public static function noFilters(): array
    {
        return [
            'missing' => [[]],
            'null' => [array_fill_keys(self::NAMES, null)],
            'empty' => [array_fill_keys(self::NAMES, '')],
            // Donde se revisan, darían 422.
            'of other lists' => [['is_active' => 'x', 'q' => str_repeat('a', 151)]],
        ];
    }

    public function testEveryFilter(): void
    {
        $filters = ProductionFilters::fromQuery(
            [
                // Sábado y futuro: como filtro sirve cualquier día.
                'date_from' => '2027-03-06',
                'date_to' => '2999-12-31',
                'product_id' => '5',
                'section_id' => '3',
                'status' => 'edited',
                'person_id' => '4',
            ],
            '2',
            '10',
        );

        self::assertSame(
            [
                'dateFrom' => '2027-03-06',
                'dateTo' => '2999-12-31',
                'productId' => 5,
                'sectionId' => 3,
                'status' => 'edited',
                'personId' => 4,
                'page' => 2,
                'perPage' => 10,
            ],
            get_object_vars($filters),
        );
    }

    /**
     * @param array<string, string> $filters
     */
    #[DataProvider('validFilters')]
    public function testValidFilters(array $filters, string $property, int|string $expected): void
    {
        self::assertSame($expected, ProductionFilters::fromQuery($filters, null, null)->{$property});
    }

    /**
     * @return array<string, array{array<string, string>, string, int|string}>
     */
    public static function validFilters(): array
    {
        return [
            'registered' => [['status' => 'registered'], 'status', 'registered'],
            'voided' => [['status' => 'voided'], 'status', 'voided'],
            'only one day' => [['date_from' => '2027-03-08', 'date_to' => '2027-03-08'], 'dateFrom', '2027-03-08'],
            'only the last day' => [['date_to' => '2027-03-08'], 'dateTo', '2027-03-08'],
            // Tiene la forma de un id, así que no es un error.
            'id larger than an integer' => [['product_id' => '99999999999999999999'], 'productId', PHP_INT_MAX],
        ];
    }

    /**
     * @param array<string, string> $filters
     * @param array<string, string> $fields
     */
    #[DataProvider('invalidFilters')]
    public function testInvalidFilters(array $filters, array $fields, ?string $page = null): void
    {
        try {
            ProductionFilters::fromQuery($filters, $page, null);
        } catch (ApiError $error) {
            self::assertSame(422, $error->status());
            self::assertSame('validation_failed', $error->errorCode());
            // Sin exigir el orden: en JSON no significa nada.
            self::assertEquals($fields, $error->fields());

            return;
        }

        self::fail('Se esperaba un ApiError.');
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: array<string, string>, 2?: string}>
     */
    public static function invalidFilters(): array
    {
        $cases = [
            'unreal first day' => [['date_from' => '2027-02-30'], ['date_from' => self::BAD_DATE]],
            'unreal last day' => [['date_to' => '08/03/2027'], ['date_to' => self::BAD_DATE]],
            'dates in the wrong order' => [
                ['date_from' => '2027-03-09', 'date_to' => '2027-03-08'],
                self::BAD_ORDER,
            ],
            // Con una que no sirve, no se comparan.
            'first day after an unreal one' => [
                ['date_from' => '2027-03-09', 'date_to' => '2027-02-30'],
                ['date_to' => self::BAD_DATE],
            ],
            'unreal first day after the last' => [
                ['date_from' => '2027-13-01', 'date_to' => '2027-03-08'],
                ['date_from' => self::BAD_DATE],
            ],
            'other status' => [['status' => 'deleted'], self::BAD_STATUS],
            'status in other case' => [['status' => 'Edited'], self::BAD_STATUS],
            'everything' => [
                [
                    'date_from' => 'x',
                    'date_to' => 'x',
                    'product_id' => 'x',
                    'section_id' => 'x',
                    'status' => 'x',
                    'person_id' => 'x',
                ],
                [
                    'date_from' => self::BAD_DATE,
                    'date_to' => self::BAD_DATE,
                    ...self::BAD_PRODUCT,
                    ...self::BAD_SECTION,
                    ...self::BAD_STATUS,
                    ...self::BAD_PERSON,
                    'page' => 'La página debe ser un número desde 1.',
                ],
                '0',
            ],
        ];

        foreach ([self::BAD_PRODUCT, self::BAD_SECTION, self::BAD_PERSON] as $error) {
            $name = array_key_first($error);

            foreach (['0', '-1', '1.5', 'abc', ' 1', "1\n", '1e3'] as $value) {
                $cases["{$name} " . json_encode($value)] = [[$name => $value], $error];
            }
        }

        return $cases;
    }
}
