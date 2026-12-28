<?php

// Comprueba la página, el estado y la búsqueda comunes a todas las listas.

declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Http\ApiError;
use App\Http\ListFilters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ListFiltersTest extends TestCase
{
    private const PAGE_ERROR = ['page' => 'La página debe ser un número desde 1.'];
    private const PER_PAGE_ERROR = ['per_page' => 'Use un número de 1 a 100.'];

    /**
     * @param array<string, string|null> $filters
     */
    #[DataProvider('absentValues')]
    public function testDefaults(array $filters, ?string $page, ?string $perPage): void
    {
        $result = ListFilters::fromQuery($filters, $page, $perPage, []);

        self::assertNull($result->isActive);
        self::assertNull($result->search);
        self::assertSame(1, $result->page);
        self::assertSame(50, $result->perPage);
    }

    /**
     * @return array<string, array{array<string, string|null>, string|null, string|null}>
     */
    public static function absentValues(): array
    {
        return [
            'absent' => [[], null, null],
            'null' => [['is_active' => null, 'q' => null], null, null],
            'empty' => [['is_active' => '', 'q' => ''], '', ''],
            'q with only spaces' => [['q' => '   '], null, null],
        ];
    }

    public function testValidValues(): void
    {
        $result = ListFilters::fromQuery(['is_active' => 'false', 'q' => ' piña '], '3', '100', []);

        self::assertFalse($result->isActive);
        self::assertSame('piña', $result->search);
        self::assertSame(3, $result->page);
        self::assertSame(100, $result->perPage);
        self::assertTrue(ListFilters::fromQuery(['is_active' => 'true'], null, null, [])->isActive);
    }

    public function testReplacesInvalidUtf8InSearch(): void
    {
        $search = ListFilters::fromQuery(['q' => "pi\xF1a"], null, null, [])->search;

        self::assertSame('pi?a', $search);
    }

    /**
     * @param array<string, string> $filters
     * @param array<string, string> $moduleErrors
     * @param array<string, string> $expected
     */
    #[DataProvider('invalidValues')]
    public function testInvalidValues(
        array $filters,
        ?string $page,
        ?string $perPage,
        array $moduleErrors,
        array $expected,
    ): void {
        try {
            ListFilters::fromQuery($filters, $page, $perPage, $moduleErrors);
        } catch (ApiError $error) {
            self::assertSame(422, $error->status());
            self::assertSame($expected, $error->fields());

            return;
        }

        self::fail('Debía responder 422.');
    }

    /**
     * @return array<string, array{
     *     array<string, string>, string|null, string|null, array<string, string>, array<string, string>
     * }>
     */
    public static function invalidValues(): array
    {
        $isActive = ['is_active' => 'Use true o false.'];
        $search = ['q' => 'La búsqueda es muy larga. Use hasta 150 caracteres.'];
        $module = ['school_year' => 'Escriba un año, como 2026.'];

        return [
            'page 0' => [[], '0', null, [], self::PAGE_ERROR],
            'negative page' => [[], '-1', null, [], self::PAGE_ERROR],
            'page as text' => [[], 'dos', null, [], self::PAGE_ERROR],
            'per_page 0' => [[], null, '0', [], self::PER_PAGE_ERROR],
            'negative per_page' => [[], null, '-1', [], self::PER_PAGE_ERROR],
            'per_page 101' => [[], null, '101', [], self::PER_PAGE_ERROR],
            'per_page as text' => [[], null, 'diez', [], self::PER_PAGE_ERROR],
            'is_active as number' => [['is_active' => '1'], null, null, [], $isActive],
            'q of 151 characters' => [['q' => str_repeat('ñ', 151)], null, null, [], $search],
            'only from the module' => [[], null, null, $module, $module],
            'all together' => [
                ['is_active' => 'si', 'q' => str_repeat('a', 151)],
                '0',
                '101',
                $module,
                [...$module, ...$isActive, ...$search, ...self::PAGE_ERROR, ...self::PER_PAGE_ERROR],
            ],
        ];
    }
}
