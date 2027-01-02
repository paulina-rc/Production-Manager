<?php

// Comprueba qué recibe y qué responde cada ruta de las producciones.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php. Las reglas
// se prueban en Integration/Productions/.

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Http\Request;
use App\Http\Response;
use App\Tests\Support\ApiClient;
use App\Tests\Support\ProductionTables;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Los cuerpos se comparan con assertSame, que también revisa los tipos, el orden
 * y que no sobre ningún campo.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ProductionEndpointsTest extends CatalogApiTestCase
{
    private const PATH = '/api/productions';
    private const TIME = '/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\z/';

    /** Un martes ya pasado: las rutas usan la fecha real. */
    private const DATE = '2026-12-01';

    private static ProductionTables $productions;

    private int $adminId;
    private int $professorId;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$productions = new ProductionTables(self::$connection);
    }

    protected function setUp(): void
    {
        parent::setUp();
        self::$productions->create();
        $this->adminId = self::allUsers()[0]['id'];
        $this->professorId = self::$tables->insertUser();
        $this->sectionId = self::$catalogs->insertSection(['name' => '10-3', 'school_year' => 2026]);
    }

    protected function tearDown(): void
    {
        self::$productions->drop();
        parent::tearDown();
    }

    public function testCreateShowListAndUpdate(): void
    {
        $client = $this->client();
        $token = $client->logIn();

        $response = $client->request('POST', self::PATH, $this->newProduction(), $token);

        self::assertSame(201, $response->status(), $response->body());
        ['created_at' => $createdAt] = ApiClient::json($response)['data'];
        self::assertMatchesRegularExpression(self::TIME, $createdAt);
        $created = [
            'id' => 1,
            'code' => 'PM-0001',
            'production_date' => self::DATE,
            'product' => ['id' => $this->productId, 'name' => 'Producto de ejemplo'],
            'section' => ['id' => $this->sectionId, 'name' => '10-3', 'school_year' => 2026],
            'quantity' => '12.50',
            'unit' => ['id' => $this->unitId, 'name' => 'Kilogramo', 'symbol' => 'kg', 'allows_decimals' => true],
            'raw_materials' => 'Materia prima de ejemplo',
            'registered_by' => ['id' => $this->professorId, 'full_name' => 'Ana Mora'],
            'processed_by' => ['id' => $this->adminId, 'full_name' => 'Luisa Vega'],
            'status' => 'registered',
            'voided_at' => null,
            'voided_by' => null,
            'void_reason' => null,
            'can_edit' => true,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ];
        self::assertBody(['data' => $created], $response);
        self::assertBody(['data' => $created], $client->request('GET', self::PATH . '/1'));

        $response = $client->request('PATCH', self::PATH . '/1', ['quantity' => 15], $token);

        self::assertSame(200, $response->status(), $response->body());
        ['updated_at' => $updatedAt] = ApiClient::json($response)['data'];
        self::assertMatchesRegularExpression(self::TIME, $updatedAt);
        $edited = [...$created, 'quantity' => '15.00', 'status' => 'edited', 'updated_at' => $updatedAt];
        self::assertBody(['data' => $edited], $response);
        self::assertBody(['data' => $edited], $client->request('GET', self::PATH . '/1'));
        self::assertBody(
            ['data' => [$edited], 'meta' => ['page' => 1, 'per_page' => 50, 'total' => 1]],
            self::list($client),
        );
    }

    public function testVoidAndHistory(): void
    {
        $professor = $this->client();
        $token = $professor->logIn();
        $admin = $this->client();
        $adminToken = $admin->logIn(self::ADMIN_EMAIL);
        $created = ApiClient::json($professor->request('POST', self::PATH, $this->newProduction(), $token))['data'];
        $edited = ApiClient::json(
            $professor->request('PATCH', self::PATH . '/1', ['quantity' => '15'], $token),
        )['data'];

        $response = $admin->request('POST', self::PATH . '/1/void', ['reason' => ' Motivo de ejemplo '], $adminToken);

        self::assertSame(200, $response->status(), $response->body());
        ['voided_at' => $voidedAt] = ApiClient::json($response)['data'];
        self::assertMatchesRegularExpression(self::TIME, $voidedAt);
        $voided = [
            ...$edited,
            'status' => 'voided',
            'voided_at' => $voidedAt,
            'voided_by' => ['id' => $this->adminId, 'full_name' => 'Luisa Vega'],
            'void_reason' => 'Motivo de ejemplo',
            'can_edit' => false,
            'updated_at' => $voidedAt,
        ];
        self::assertBody(['data' => $voided], $response);
        self::assertBody(['data' => $voided], $admin->request('GET', self::PATH . '/1'));

        $response = $professor->request('GET', self::PATH . '/1/history');

        self::assertSame(200, $response->status(), $response->body());
        $user = ['id' => $this->professorId, 'full_name' => 'Ana Mora', 'role' => 'professor'];
        $product = ['id' => $this->productId, 'name' => 'Producto de ejemplo'];
        $processor = ['id' => $this->adminId, 'name' => 'Luisa Vega'];
        self::assertBody(
            [
                'data' => [
                    [
                        'id' => 3,
                        'action' => 'void',
                        'user' => ['id' => $this->adminId, 'full_name' => 'Luisa Vega', 'role' => 'admin'],
                        'changes' => [],
                        'reason' => 'Motivo de ejemplo',
                        'created_at' => $voidedAt,
                    ],
                    [
                        'id' => 2,
                        'action' => 'update',
                        'user' => $user,
                        'changes' => [['field' => 'quantity', 'from' => '12.50', 'to' => '15.00']],
                        'reason' => null,
                        'created_at' => $edited['updated_at'],
                    ],
                    [
                        'id' => 1,
                        'action' => 'create',
                        'user' => $user,
                        'changes' => [
                            ['field' => 'production_date', 'from' => null, 'to' => self::DATE],
                            ['field' => 'product', 'from' => null, 'to' => $product],
                            ['field' => 'section', 'from' => null, 'to' => ['id' => $this->sectionId, 'name' => '10-3']],
                            ['field' => 'quantity', 'from' => null, 'to' => '12.50'],
                            ['field' => 'unit', 'from' => null, 'to' => ['id' => $this->unitId, 'name' => 'Kilogramo']],
                            ['field' => 'raw_materials', 'from' => null, 'to' => 'Materia prima de ejemplo'],
                            ['field' => 'processed_by', 'from' => null, 'to' => $processor],
                        ],
                        'reason' => null,
                        'created_at' => $created['created_at'],
                    ],
                ],
                'meta' => ['page' => 1, 'per_page' => 50, 'total' => 3],
            ],
            $response,
        );
    }

    public function testHistoryPages(): void
    {
        $id = $this->insertProduction();
        self::$productions->insertChange($id, $this->adminId, 'create');
        self::$productions->insertChange($id, $this->adminId, 'update');
        $client = $this->client();
        $client->logIn();
        $path = self::PATH . "/{$id}/history";

        $body = ApiClient::json(self::list($client, ['page' => '2', 'per_page' => '1'], $path));

        self::assertSame(['create'], array_column($body['data'], 'action'));
        self::assertSame(['page' => 2, 'per_page' => 1, 'total' => 2], $body['meta']);

        $response = self::list($client, ['page' => '0', 'per_page' => '101'], $path);

        self::assertError(422, 'validation_failed', self::INVALID_DATA, $response, [
            'page' => 'La página debe ser un número desde 1.',
            'per_page' => 'Use un número de 1 a 100.',
        ]);
    }

    /**
     * @param array<string, string> $query
     * @param list<int> $ids
     * @param array<string, int> $meta
     */
    #[DataProvider('filters')]
    public function testEveryFilterArrives(array $query, array $ids, array $meta): void
    {
        $this->insertProduction(['production_date' => '2026-11-30']);
        $id = $this->insertProduction([
            'product_id' => self::$catalogs->insertProduct($this->unitId, ['name' => 'Otro']),
            'section_id' => self::$catalogs->insertSection(['name' => '10-4', 'school_year' => 2026]),
            'processed_by' => $this->professorId,
        ]);
        self::$productions->insertChange($id, $this->adminId, 'update');
        $client = $this->client();
        $client->logIn();

        $body = ApiClient::json(self::list($client, $query));

        self::assertSame($ids, array_column($body['data'], 'id'));
        self::assertSame($meta, $body['meta']);
    }

    /**
     * Las tablas empiezan vacías: la segunda producción usa el producto 2, la
     * sección 3 y la persona 2.
     *
     * @return array<string, array{array<string, string>, list<int>, array<string, int>}>
     */
    public static function filters(): array
    {
        $one = ['page' => 1, 'per_page' => 50, 'total' => 1];

        return [
            'date_from' => [['date_from' => '2026-12-01'], [2], $one],
            'date_to' => [['date_to' => '2026-11-30'], [1], $one],
            'product_id' => [['product_id' => '2'], [2], $one],
            'section_id' => [['section_id' => '3'], [2], $one],
            'status' => [['status' => 'edited'], [2], $one],
            'person_id' => [['person_id' => '2'], [2], $one],
            'page' => [['page' => '2', 'per_page' => '1'], [1], ['page' => 2, 'per_page' => 1, 'total' => 2]],
        ];
    }

    public function testInvalidFilters(): void
    {
        $client = $this->client();
        $client->logIn();
        $names = ['date_from', 'date_to', 'product_id', 'section_id', 'status', 'person_id', 'page', 'per_page'];

        $response = self::list($client, array_fill_keys($names, 'x'));

        self::assertError(422, 'validation_failed', self::INVALID_DATA, $response, [
            'date_from' => 'La fecha no es válida.',
            'date_to' => 'La fecha no es válida.',
            'product_id' => 'Elija un producto válido.',
            'section_id' => 'Elija una sección válida.',
            'status' => 'Elija un estado válido.',
            'person_id' => 'Elija una persona válida.',
            'page' => 'La página debe ser un número desde 1.',
            'per_page' => 'Use un número de 1 a 100.',
        ]);
    }

    /**
     * @param list<bool> $expected Si puede editar la de otra persona, que solo
     *     procesó, y la que registró.
     */
    #[DataProvider('roles')]
    public function testCanEditDependsOnTheRole(string $role, array $expected): void
    {
        $userId = self::$tables->insertUser(['email' => 'rol@example.com', 'role' => $role]);
        $othersId = $this->insertProduction(['processed_by' => $userId]);
        $ownId = $this->insertProduction(['registered_by' => $userId]);
        $client = $this->client();
        $client->logIn('rol@example.com');

        $listed = array_column(ApiClient::json(self::list($client))['data'], 'can_edit', 'id');

        self::assertSame($expected, [$listed[$othersId], $listed[$ownId]]);

        foreach ($listed as $id => $canEdit) {
            $shown = ApiClient::json($client->request('GET', self::PATH . "/{$id}"))['data'];
            self::assertSame($canEdit, $shown['can_edit']);
        }
    }

    /**
     * @return array<string, array{string, list<bool>}>
     */
    public static function roles(): array
    {
        return [
            'admin' => ['admin', [true, true]],
            'administration' => ['administration', [true, true]],
            'professor' => ['professor', [false, true]],
        ];
    }

    /**
     * La registró quien pregunta: si no estuviera anulada, los tres roles
     * podrían editarla.
     */
    #[TestWith(['admin'])]
    #[TestWith(['administration'])]
    #[TestWith(['professor'])]
    public function testNobodyCanEditAVoidedProduction(string $role): void
    {
        $userId = self::$tables->insertUser(['email' => 'rol@example.com', 'role' => $role]);
        $id = $this->insertProduction([
            'registered_by' => $userId,
            'voided_at' => '2026-12-02 16:30:00',
            'voided_by' => $this->adminId,
            'void_reason' => 'Motivo de ejemplo',
        ]);
        // Sin anular, para comprobar que el filtro llega.
        $this->insertProduction(['registered_by' => $userId]);
        $client = $this->client();
        $client->logIn('rol@example.com');

        $shown = ApiClient::json($client->request('GET', self::PATH . "/{$id}"))['data'];

        self::assertSame('voided', $shown['status']);
        self::assertSame('2026-12-02T16:30:00Z', $shown['voided_at']);
        self::assertSame(['id' => $this->adminId, 'full_name' => 'Luisa Vega'], $shown['voided_by']);
        self::assertSame('Motivo de ejemplo', $shown['void_reason']);
        self::assertFalse($shown['can_edit']);
        self::assertBody(
            ['data' => [$shown], 'meta' => ['page' => 1, 'per_page' => 50, 'total' => 1]],
            self::list($client, ['status' => 'voided']),
        );
    }

    /**
     * @return array<string, int|string> Los datos para registrar una.
     */
    private function newProduction(): array
    {
        return [
            'production_date' => self::DATE,
            'product_id' => $this->productId,
            'section_id' => $this->sectionId,
            'quantity' => '12.5',
            'raw_materials' => 'Materia prima de ejemplo',
            'processed_by' => $this->adminId,
        ];
    }

    /**
     * Crea una producción que registró y procesó Admin.
     *
     * @param array<string, int|string> $values Las columnas que deben ser
     *     distintas.
     */
    private function insertProduction(array $values = []): int
    {
        return self::$productions->insertProduction([
            'production_date' => self::DATE,
            'product_id' => $this->productId,
            'section_id' => $this->sectionId,
            'unit_id' => $this->unitId,
            'registered_by' => $this->adminId,
            'processed_by' => $this->adminId,
            ...$values,
        ]);
    }

    /**
     * @param array<string, string> $query
     */
    private static function list(ApiClient $client, array $query = [], string $path = self::PATH): Response
    {
        return $client->send(Request::create('GET', $path, $query, '', [], ApiClient::IP));
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function assertBody(array $body, Response $response): void
    {
        self::assertSame($body, ApiClient::json($response));
    }
}
