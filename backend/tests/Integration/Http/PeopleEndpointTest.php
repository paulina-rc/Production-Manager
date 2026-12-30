<?php

// Comprueba quién lee la lista de personas, qué trae y cómo se filtra.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Http\Request;
use App\Http\Response;
use App\Tests\Support\ApiClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PeopleEndpointTest extends UserApiTestCase
{
    private const PATH = '/api/people';

    /**
     * assertSame revisa también que no sobre ningún campo, como el correo.
     */
    #[DataProvider('roles')]
    public function testEveryRoleReadsOnlyThreeFields(string $role): void
    {
        $inactiveId = self::insertAdmin(['is_active' => false]);
        $id = self::$tables->insertUser(['role' => $role]);
        $client = $this->client();
        $client->logIn();

        $response = self::list($client);

        self::assertSame(200, $response->status(), $response->body());
        self::assertSame(
            [
                'data' => [
                    ['id' => $id, 'full_name' => 'Ana Mora', 'is_active' => true],
                    ['id' => $inactiveId, 'full_name' => 'Luisa Vega', 'is_active' => false],
                ],
                'meta' => ['page' => 1, 'per_page' => 50, 'total' => 2],
            ],
            ApiClient::json($response),
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function roles(): array
    {
        return [
            'admin' => ['admin'],
            'professor' => ['professor'],
            'administration' => ['administration'],
        ];
    }

    public function testWithoutSessionIsUnauthenticated(): void
    {
        self::$tables->insertUser();

        self::assertError(401, 'unauthenticated', self::UNAUTHENTICATED, self::list($this->client()));
    }

    public function testMustChangeTemporaryPasswordFirst(): void
    {
        self::$tables->insertUser(self::TEMPORARY);
        $client = $this->client();
        $client->logIn();

        self::assertError(403, 'password_change_required', self::CHANGE_REQUIRED, self::list($client));
    }

    /**
     * @param array<string, string> $query
     * @param list<string> $names
     * @param array<string, int> $meta
     */
    #[DataProvider('filters')]
    public function testFiltersAndPaginates(array $query, array $names, array $meta): void
    {
        $client = $this->clientWithSamples();

        $response = self::list($client, $query);

        self::assertSame(200, $response->status(), $response->body());
        $body = ApiClient::json($response);
        self::assertSame($names, array_column($body['data'], 'full_name'));
        self::assertSame($meta, $body['meta']);
    }

    /**
     * @return array<string, array{array<string, string>, list<string>, array<string, int>}>
     */
    public static function filters(): array
    {
        $everyone = ['Álvaro Solís', 'Ana Mora', 'Berta Rojas'];
        $meta = static fn (int $total, int $page = 1, int $perPage = 50): array
            => ['page' => $page, 'per_page' => $perPage, 'total' => $total];

        return [
            'none' => [[], $everyone, $meta(3)],
            'empty' => [['is_active' => '', 'page' => '', 'per_page' => ''], $everyone, $meta(3)],
            'active' => [['is_active' => 'true'], ['Álvaro Solís', 'Ana Mora'], $meta(2)],
            'inactive' => [['is_active' => 'false'], ['Berta Rojas'], $meta(1)],
            'first page' => [['per_page' => '2'], ['Álvaro Solís', 'Ana Mora'], $meta(3, 1, 2)],
            'last page' => [['page' => '2', 'per_page' => '2'], ['Berta Rojas'], $meta(3, 2, 2)],
            'after last page' => [['page' => '3', 'per_page' => '2'], [], $meta(3, 3, 2)],
            // Donde q se revisa, daría 422.
            'ignores q' => [['q' => str_repeat('a', 151)], $everyone, $meta(3)],
        ];
    }

    public function testSortsByNameThenId(): void
    {
        $second = self::$tables->insertUser(['full_name' => 'Berta', 'email' => 'z@example.com']);
        $third = self::$tables->insertUser(['full_name' => 'Berta', 'email' => 'b@example.com']);
        $first = self::$tables->insertUser();
        $client = $this->client();
        $client->logIn();

        $data = ApiClient::json(self::list($client))['data'];

        self::assertSame([$first, $second, $third], array_column($data, 'id'));
    }

    public function testInvalidFilters(): void
    {
        $response = self::list(
            $this->clientWithSamples(),
            ['is_active' => '1', 'page' => '0', 'per_page' => '101'],
        );

        self::assertError(422, 'validation_failed', self::INVALID_DATA, $response, [
            'is_active' => 'Use true o false.',
            'page' => 'La página debe ser un número desde 1.',
            'per_page' => 'Use un número de 1 a 100.',
        ]);
    }

    private function clientWithSamples(): ApiClient
    {
        self::$tables->insertUser(['full_name' => 'Berta Rojas', 'email' => 'b@example.com', 'is_active' => false]);
        self::$tables->insertUser(['full_name' => 'Álvaro Solís', 'email' => 'c@example.com']);
        self::$tables->insertUser();
        $client = $this->client();
        $client->logIn();

        return $client;
    }

    /**
     * @param array<string, string> $query
     */
    private static function list(ApiClient $client, array $query = []): Response
    {
        return $client->send(Request::create('GET', self::PATH, $query, '', [], ApiClient::IP));
    }
}
