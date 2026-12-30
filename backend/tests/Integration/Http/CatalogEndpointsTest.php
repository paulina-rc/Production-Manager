<?php

// Comprueba qué recibe y qué responde cada ruta de los catálogos.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php. Las reglas
// se prueban en Integration/Catalogs/.

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Http\Request;
use App\Http\Response;
use App\Tests\Support\ApiClient;
use App\Tests\Support\ProductionTables;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Los cuerpos se comparan con assertSame, que también revisa los tipos, el orden
 * y que no sobre ningún campo.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CatalogEndpointsTest extends CatalogApiTestCase
{
    private const MALFORMED = 'El JSON del pedido está mal formado.';
    private const TIME = '/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\z/';
    private const PATHS = ['/api/units', '/api/products', '/api/sections'];

    /** La hora de los datos de CatalogTables, como la responde la API. */
    private const CREATED_AT = '2026-12-01T00:00:00Z';

    private static ProductionTables $productions;

    private ApiClient $admin;
    private string $token;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$productions = new ProductionTables(self::$connection);
    }

    protected function setUp(): void
    {
        parent::setUp();
        self::$productions->create();
        $this->admin = $this->client();
        $this->token = $this->admin->logIn(self::ADMIN_EMAIL);
    }

    protected function tearDown(): void
    {
        self::$productions->drop();
        parent::tearDown();
    }

    public function testUnits(): void
    {
        $saved = [
            'id' => $this->unitId,
            'name' => 'Kilogramo',
            'symbol' => 'kg',
            'allows_decimals' => true,
            'is_active' => true,
            'product_count' => 1,
            'created_at' => self::CREATED_AT,
        ];
        $input = ['name' => 'Caja', 'symbol' => 'caja', 'allows_decimals' => false];
        $changes = ['name' => 'Bolsa', 'symbol' => 'bolsa', 'allows_decimals' => true, 'is_active' => false];

        $this->assertReadBodies('/api/units', $saved);
        $this->assertWriteBodies('/api/units', $input, [...$saved, ...$input, 'product_count' => 0], $changes);
    }

    public function testProducts(): void
    {
        $saved = [
            'id' => $this->productId,
            'name' => 'Producto de ejemplo',
            'default_unit_id' => $this->unitId,
            'unit' => ['id' => $this->unitId, 'name' => 'Kilogramo', 'symbol' => 'kg', 'allows_decimals' => true],
            'is_active' => true,
            'production_count' => 1,
            'created_at' => self::CREATED_AT,
        ];
        $input = ['name' => 'Nuevo', 'default_unit_id' => $this->unitId];
        $box = ['name' => 'Caja', 'symbol' => 'caja', 'allows_decimals' => false];
        $boxId = self::$catalogs->insertUnit($box);
        $changes = ['name' => 'Otro nombre', 'default_unit_id' => $boxId, 'is_active' => false];

        $this->insertProduction();
        $this->assertReadBodies('/api/products', $saved);
        $this->assertWriteBodies(
            '/api/products',
            $input,
            [...$saved, ...$input, 'production_count' => 0],
            $changes,
            ['unit' => ['id' => $boxId, ...$box]],
        );
    }

    public function testSections(): void
    {
        $saved = [
            'id' => $this->sectionId,
            'name' => '10-1',
            'school_year' => 2027,
            'is_active' => true,
            'production_count' => 1,
            'created_at' => self::CREATED_AT,
        ];
        // 2026 siempre se acepta: las rutas usan la fecha real.
        $input = ['name' => '12-2', 'school_year' => 2026];

        $this->insertProduction();
        $this->assertReadBodies('/api/sections', $saved);
        $this->assertWriteBodies(
            '/api/sections',
            $input,
            [...$saved, ...$input, 'production_count' => 0],
            ['name' => '11-3', 'is_active' => false],
        );
    }

    /**
     * @param array<string, string> $query
     * @param list<string> $names
     * @param array<string, int> $meta
     */
    #[DataProvider('filters')]
    public function testFiltersAndPaginates(string $path, array $query, array $names, array $meta): void
    {
        self::$catalogs->insertUnit(['name' => 'Arroba', 'symbol' => '@', 'is_active' => false]);
        self::$catalogs->insertProduct($this->unitId, ['name' => 'Ayote', 'is_active' => false]);
        self::$catalogs->insertSection(['name' => '11-1', 'school_year' => 2026, 'is_active' => false]);

        $response = $this->list($path, $query);

        self::assertSame(200, $response->status(), $response->body());
        $body = ApiClient::json($response);
        self::assertSame($names, array_column($body['data'], 'name'));
        self::assertSame($meta, $body['meta']);
    }

    /**
     * @return array<string, array{string, array<string, string>, list<string>, array<string, int>}>
     */
    public static function filters(): array
    {
        $meta = static fn (int $total, int $page = 1, int $perPage = 50): array
            => ['page' => $page, 'per_page' => $perPage, 'total' => $total];
        $secondPage = ['page' => '2', 'per_page' => '1'];
        // Donde q se revisa, daría 422.
        $ignored = ['q' => str_repeat('a', 151)];

        return [
            'units by state' => ['/api/units', ['is_active' => 'false'], ['Arroba'], $meta(1)],
            'units by page' => ['/api/units', $secondPage, ['Kilogramo'], $meta(2, 2, 1)],
            'units ignore q' => ['/api/units', $ignored, ['Arroba', 'Kilogramo'], $meta(2)],
            'products by state' => ['/api/products', ['is_active' => 'false'], ['Ayote'], $meta(1)],
            'products by name' => ['/api/products', ['q' => 'EJEMPLO'], ['Producto de ejemplo'], $meta(1)],
            'products by page' => ['/api/products', $secondPage, ['Producto de ejemplo'], $meta(2, 2, 1)],
            'sections by state' => ['/api/sections', ['is_active' => 'false'], ['11-1'], $meta(1)],
            'sections by year' => ['/api/sections', ['school_year' => '2027'], ['10-1'], $meta(1)],
            'sections by page' => ['/api/sections', $secondPage, ['11-1'], $meta(2, 2, 1)],
            'sections ignore q' => ['/api/sections', $ignored, ['10-1', '11-1'], $meta(2)],
        ];
    }

    public function testInvalidFilters(): void
    {
        $query = [
            'school_year' => 'x',
            'is_active' => '1',
            'q' => str_repeat('a', 151),
            'page' => '0',
            'per_page' => '101',
        ];
        $isActive = ['is_active' => 'Use true o false.'];
        $pages = [
            'page' => 'La página debe ser un número desde 1.',
            'per_page' => 'Use un número de 1 a 100.',
        ];
        $expected = [
            '/api/units' => [...$isActive, ...$pages],
            '/api/products' => [
                ...$isActive,
                'q' => 'La búsqueda es muy larga. Use hasta 150 caracteres.',
                ...$pages,
            ],
            '/api/sections' => ['school_year' => 'Escriba un año, como 2026.', ...$isActive, ...$pages],
        ];

        foreach ($expected as $path => $fields) {
            self::assertError(422, 'validation_failed', self::INVALID_DATA, $this->list($path, $query), $fields);
        }
    }

    public function testCannotDeactivateUnitInUse(): void
    {
        $before = self::allCatalogs();

        $response = $this->request('PATCH', "/api/units/{$this->unitId}", ['is_active' => false]);

        self::assertError(
            409,
            'unit_in_use',
            'Hay productos activos que usan esta unidad. Cámbieles la unidad o desactívelos antes de desactivarla.',
            $response,
        );
        self::assertSame($before, self::allCatalogs());
    }

    public function testCannotReactivateProductWithInactiveUnit(): void
    {
        $unitId = self::$catalogs->insertUnit(['name' => 'Caja', 'symbol' => 'caja', 'is_active' => false]);
        $productId = self::$catalogs->insertProduct($unitId, ['name' => 'Otro', 'is_active' => false]);
        $before = self::allCatalogs();

        $response = $this->request('PATCH', "/api/products/{$productId}", ['is_active' => true]);

        self::assertError(
            409,
            'unit_inactive',
            'La unidad de este producto está inactiva. Actívela o elija otra antes de activar el producto.',
            $response,
        );
        self::assertSame($before, self::allCatalogs());
    }

    public function testMalformedJson(): void
    {
        $before = self::allCatalogs();
        $ids = array_combine(self::PATHS, [$this->unitId, $this->productId, $this->sectionId]);

        foreach ($ids as $path => $id) {
            foreach (['POST' => $path, 'PATCH' => "{$path}/{$id}"] as $method => $target) {
                $response = self::sendBody($this->admin, $method, $target, '{mal', $this->token);

                self::assertError(400, 'bad_request', self::MALFORMED, $response);
            }

            // El 404 va antes.
            $response = self::sendBody($this->admin, 'PATCH', "{$path}/999", '{mal', $this->token);

            self::assertError(404, 'not_found', self::NOT_FOUND, $response);
        }

        self::assertSame($before, self::allCatalogs());
    }

    public function testMissingIdIsNotFound(): void
    {
        $sessionId = $this->admin->sessionId;

        foreach (self::PATHS as $path) {
            // El último no cabe en un entero de PHP.
            foreach (['999', 'abc', '99999999999999999999'] as $id) {
                foreach (['GET' => null, 'PATCH' => ['is_active' => true]] as $method => $body) {
                    // Con abc se responde sin abrir la sesión, y ApiClient lo
                    // toma como que la cookie se borró.
                    $this->admin->sessionId = $sessionId;
                    $response = $this->request($method, "{$path}/{$id}", $body);

                    self::assertError(404, 'not_found', self::NOT_FOUND, $response);
                }
            }
        }
    }

    /**
     * Registra una producción con el producto y la sección que ya hay.
     */
    private function insertProduction(): void
    {
        $userId = self::$tables->insertUser();
        self::$productions->insertProduction([
            'product_id' => $this->productId,
            'section_id' => $this->sectionId,
            'unit_id' => $this->unitId,
            'registered_by' => $userId,
            'processed_by' => $userId,
        ]);
    }

    /**
     * Ver y listar.
     *
     * @param array<string, mixed> $saved Cómo se responde el único que hay.
     */
    private function assertReadBodies(string $path, array $saved): void
    {
        self::assertBody(200, ['data' => $saved], $this->request('GET', "{$path}/{$saved['id']}"));
        self::assertBody(
            200,
            ['data' => [$saved], 'meta' => ['page' => 1, 'per_page' => 50, 'total' => 1]],
            $this->list($path, []),
        );
    }

    /**
     * Crear y editar; después de cada uno, ver responde lo mismo.
     *
     * @param array<string, mixed> $input Lo que se manda al crear.
     * @param array<string, mixed> $created Cómo se responde el nuevo, menos el
     *     id y la hora, que pone el sistema.
     * @param array<string, mixed> $changes Lo que se manda al editarlo.
     * @param array<string, mixed> $alsoChanged Lo que además cambia en la
     *     respuesta.
     */
    private function assertWriteBodies(
        string $path,
        array $input,
        array $created,
        array $changes,
        array $alsoChanged = [],
    ): void {
        $response = $this->request('POST', $path, $input);
        self::assertSame(201, $response->status(), $response->body());
        ['id' => $id, 'created_at' => $createdAt] = ApiClient::json($response)['data'];
        self::assertIsInt($id);
        self::assertMatchesRegularExpression(self::TIME, $createdAt);

        // Repetir una clave conserva su lugar: el orden sigue siendo el mismo.
        $new = [...$created, 'id' => $id, 'created_at' => $createdAt];
        self::assertBody(201, ['data' => $new], $response);
        self::assertBody(200, ['data' => $new], $this->request('GET', "{$path}/{$id}"));

        $edited = [...$new, ...$changes, ...$alsoChanged];
        self::assertBody(200, ['data' => $edited], $this->request('PATCH', "{$path}/{$id}", $changes));
        self::assertBody(200, ['data' => $edited], $this->request('GET', "{$path}/{$id}"));
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function request(string $method, string $path, ?array $body = null): Response
    {
        return $this->admin->request($method, $path, $body, $this->token);
    }

    /**
     * @param array<string, string> $query
     */
    private function list(string $path, array $query): Response
    {
        return $this->admin->send(Request::create('GET', $path, $query, '', [], ApiClient::IP));
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function assertBody(int $status, array $body, Response $response): void
    {
        self::assertSame($status, $response->status(), $response->body());
        self::assertSame($body, ApiClient::json($response));
    }
}
