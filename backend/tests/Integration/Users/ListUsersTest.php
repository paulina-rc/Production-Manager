<?php

// Comprueba los filtros, el orden y las páginas al listar las cuentas.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Users;

use App\Users\UserAccount;
use PHPUnit\Framework\Attributes\DataProvider;

final class ListUsersTest extends UserServiceTestCase
{
    /**
     * @param array<string, string|null> $filters
     * @param list<string> $expected Los nombres, en orden.
     */
    #[DataProvider('filters')]
    public function testFilters(array $filters, array $expected): void
    {
        self::insertSamples();

        $result = self::service()->list($filters);

        self::assertSame($expected, self::names($result['users']));
        self::assertSame(count($expected), $result['total']);
    }

    /**
     * @return array<string, array{array<string, string|null>, list<string>}>
     */
    public static function filters(): array
    {
        $everyone = ['Álvaro Solís', 'Beatriz 100% Rojas', 'Carla Mora', 'Diego_Vega'];

        return [
            'none' => [[], $everyone],
            'empty' => [['role' => '', 'is_active' => '', 'q' => ''], $everyone],
            'null' => [['role' => null, 'is_active' => null, 'q' => null], $everyone],
            'only spaces' => [['q' => '   '], $everyone],
            'role' => [['role' => 'professor'], ['Beatriz 100% Rojas', 'Diego_Vega']],
            'active' => [['is_active' => 'true'], ['Álvaro Solís', 'Beatriz 100% Rojas']],
            'inactive' => [['is_active' => 'false'], ['Carla Mora', 'Diego_Vega']],
            'q in name' => [['q' => 'Mora'], ['Carla Mora']],
            'q in email' => [['q' => 'direccion@'], ['Álvaro Solís']],
            'q in name or email' => [['q' => 'vega'], ['Carla Mora', 'Diego_Vega']],
            'q ignores case and accents' => [['q' => 'ALVARO SOLIS'], ['Álvaro Solís']],
            'q with spaces around' => [['q' => '  carla  '], ['Carla Mora']],
            'q without matches' => [['q' => 'nadie'], []],
            // Como comodines, coincidirían con todas.
            'percent is text' => [['q' => '%'], ['Beatriz 100% Rojas']],
            'underscore is text' => [['q' => '_'], ['Diego_Vega']],
            // Es el carácter con que se escapan los otros dos.
            'exclamation mark is text' => [['q' => '!'], []],
            'longest q' => [['q' => str_repeat('ñ', 150)], []],
            'all together' => [
                ['role' => 'professor', 'is_active' => 'false', 'q' => 'example.com'],
                ['Diego_Vega'],
            ],
        ];
    }

    public function testSortsByNameThenId(): void
    {
        $second = self::$tables->insertUser(['full_name' => 'Berta', 'email' => 'z@example.com']);
        $third = self::$tables->insertUser(['full_name' => 'Berta', 'email' => 'a@example.com']);
        $first = self::$tables->insertUser(['full_name' => 'Ángela', 'email' => 'm@example.com']);

        $ids = array_map(static fn (UserAccount $user): int => $user->id, self::service()->list()['users']);

        self::assertSame([$first, $second, $third], $ids);
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('pages')]
    public function testPages(?string $page, ?string $perPage, array $expected, int $pageNumber, int $perPageNumber): void
    {
        self::insertSamples();

        $result = self::service()->list([], $page, $perPage);

        self::assertSame($expected, self::names($result['users']));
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
        $everyone = ['Álvaro Solís', 'Beatriz 100% Rojas', 'Carla Mora', 'Diego_Vega'];

        return [
            'default' => [null, null, $everyone, 1, 50],
            'empty' => ['', '', $everyone, 1, 50],
            'first' => ['1', '3', ['Álvaro Solís', 'Beatriz 100% Rojas', 'Carla Mora'], 1, 3],
            'last' => ['2', '3', ['Diego_Vega'], 2, 3],
            'after last' => ['3', '3', [], 3, 3],
            'largest size' => ['1', '100', $everyone, 1, 100],
            // Pasa de la última, aunque la posición no quepa en un entero.
            'huge' => [(string) PHP_INT_MAX, '100', [], PHP_INT_MAX, 100],
        ];
    }

    public function testTotalCountsOnlyFilteredUsers(): void
    {
        self::insertSamples();

        $result = self::service()->list(['role' => 'professor'], '2', '1');

        self::assertSame(['Diego_Vega'], self::names($result['users']));
        self::assertSame(2, $result['total']);
    }

    public function testEmptyTable(): void
    {
        self::assertSame(['users' => [], 'total' => 0, 'page' => 1, 'per_page' => 50], self::service()->list());
    }

    /**
     * @param array<string, string> $filters
     * @param array<string, string> $fields
     */
    #[DataProvider('invalidValues')]
    public function testInvalidValues(array $filters, ?string $page, ?string $perPage, array $fields): void
    {
        self::assertApiError(
            422,
            'validation_failed',
            $fields,
            static fn () => self::service()->list($filters, $page, $perPage),
        );
    }

    /**
     * @return array<string, array{array<string, string>, string|null, string|null, array<string, string>}>
     */
    public static function invalidValues(): array
    {
        $role = ['role' => 'Elija un rol válido.'];
        $isActive = ['is_active' => 'Use true o false.'];
        $search = ['q' => 'La búsqueda es muy larga. Use hasta 150 caracteres.'];
        $page = ['page' => 'La página debe ser un número desde 1.'];
        $perPage = ['per_page' => 'Use un número de 1 a 100.'];

        return [
            'unknown role' => [['role' => 'otro'], null, null, $role],
            'is_active as number' => [['is_active' => '1'], null, null, $isActive],
            'q of 151 characters' => [['q' => str_repeat('ñ', 151)], null, null, $search],
            'page 0' => [[], '0', null, $page],
            'page as text' => [[], 'dos', null, $page],
            'per_page 0' => [[], null, '0', $perPage],
            'per_page 101' => [[], null, '101', $perPage],
            'all together' => [
                ['role' => 'otro', 'is_active' => 'si', 'q' => str_repeat('a', 151)],
                '-1',
                '1.5',
                [...$role, ...$isActive, ...$search, ...$page, ...$perPage],
            ],
        ];
    }

    public function testReturnsOnlyPublicFields(): void
    {
        self::$tables->insertUser();

        self::assertOnlyPublicFields(self::service()->list()['users'][0]);
    }

    /**
     * Van desordenadas, para que el orden no salga bien por casualidad.
     */
    private static function insertSamples(): void
    {
        $samples = [
            ['Diego_Vega', 'diego@example.com', 'professor', false],
            ['Beatriz 100% Rojas', 'beatriz@example.com', 'professor', true],
            ['Álvaro Solís', 'direccion@example.com', 'admin', true],
            ['Carla Mora', 'vega@example.com', 'administration', false],
        ];

        foreach ($samples as [$name, $email, $role, $isActive]) {
            self::$tables->insertUser([
                'full_name' => $name,
                'email' => $email,
                'role' => $role,
                'is_active' => $isActive,
            ]);
        }
    }

    /**
     * @param list<UserAccount> $users
     * @return list<string>
     */
    private static function names(array $users): array
    {
        return array_map(static fn (UserAccount $user): string => $user->fullName, $users);
    }
}
