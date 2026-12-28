<?php

// Comprueba qué recibe y qué responde cada ruta de cuentas.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php. Las reglas
// se prueban en Integration/Users/.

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
final class UserEndpointsTest extends UserApiTestCase
{
    private const MALFORMED = 'El JSON del pedido está mal formado.';
    private const TIME = '/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\z/';
    private const TEMPORARY_SECONDS = 72 * 60 * 60;

    /** Lo que responde la API de la cuenta de insertUser(), menos el id. */
    private const ANA = [
        'full_name' => 'Ana Mora',
        'email' => 'ana@example.com',
        'role' => 'professor',
        'is_active' => true,
        'must_change_password' => false,
        'temporary_password_expires_at' => null,
        'last_login_at' => null,
        'created_at' => '2026-12-01T00:00:00Z',
    ];

    private int $adminId;
    private ApiClient $admin;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adminId = self::insertAdmin();
        $this->admin = $this->client();
        $this->token = $this->admin->logIn(self::ADMIN_EMAIL);
    }

    public function testShowsAccount(): void
    {
        $id = self::$tables->insertUser();
        $withDatesId = self::$tables->insertUser([
            'email' => 'otra@example.com',
            'is_active' => false,
            'last_login_at' => '2027-01-14 14:20:00',
            ...self::TEMPORARY,
        ]);

        // assertSame también revisa el orden y que no sobre ningún campo, como
        // password_hash o session_version.
        self::assertData(200, ['id' => $id, ...self::ANA], $this->request('GET', "/api/users/{$id}"));
        self::assertData(
            200,
            [
                'id' => $withDatesId,
                ...self::ANA,
                'email' => 'otra@example.com',
                'is_active' => false,
                'must_change_password' => true,
                'temporary_password_expires_at' => '2099-01-01T00:00:00Z',
                'last_login_at' => '2027-01-14T14:20:00Z',
            ],
            $this->request('GET', "/api/users/{$withDatesId}"),
        );
    }

    public function testUpdatesAccount(): void
    {
        $id = self::$tables->insertUser();
        $changes = [
            'full_name' => 'Ana Rojas',
            'email' => 'rojas@example.com',
            'role' => 'administration',
            'is_active' => false,
        ];

        $response = $this->request('PATCH', "/api/users/{$id}", $changes);

        self::assertData(200, ['id' => $id, ...self::ANA, ...$changes], $response);
        self::assertData(200, ['id' => $id, ...self::ANA, ...$changes], $this->request('GET', "/api/users/{$id}"));
    }

    /**
     * Se crea un administrador porque, al cambiar la contraseña, ya debe poder
     * usar estas rutas: así se ve que lo único que lo frenaba era el cambio.
     */
    public function testCreatedAccountLogsInAndMustChangePassword(): void
    {
        $response = $this->request('POST', '/api/users', [
            'full_name' => 'Persona Nueva',
            'email' => 'nueva@example.com',
            'role' => 'admin',
        ]);

        $data = ApiClient::json($response)['data'];
        self::assertData(
            201,
            [
                'id' => $data['id'],
                'full_name' => 'Persona Nueva',
                'email' => 'nueva@example.com',
                'role' => 'admin',
                'is_active' => true,
                'must_change_password' => true,
                'temporary_password_expires_at' => $data['temporary_password_expires_at'],
                'last_login_at' => null,
                'created_at' => $data['created_at'],
                'temporary_password' => $data['temporary_password'],
            ],
            $response,
        );
        self::assertMatchesRegularExpression(self::TIME, $data['created_at']);
        self::assertMatchesRegularExpression(self::TIME, $data['temporary_password_expires_at']);
        self::assertSame(
            self::TEMPORARY_SECONDS,
            strtotime($data['temporary_password_expires_at']) - strtotime($data['created_at']),
        );

        // La contraseña no se vuelve a mostrar.
        unset($data['temporary_password']);
        self::assertData(200, $data, $this->request('GET', "/api/users/{$data['id']}"));

        $temporary = ApiClient::json($response)['data']['temporary_password'];
        $client = $this->client();
        $token = $client->logIn('nueva@example.com', $temporary);
        self::assertError(
            403,
            'password_change_required',
            self::CHANGE_REQUIRED,
            $client->request('GET', '/api/users'),
        );

        $changed = $client->request(
            'POST',
            '/api/session/password',
            ['current_password' => $temporary, 'new_password' => 'otroejemplo2027'],
            $token,
        );
        self::assertSame(200, $changed->status(), $changed->body());
        self::assertSame(200, $client->request('GET', '/api/users')->status());
    }

    public function testListsAccounts(): void
    {
        $id = self::$tables->insertUser();

        $response = $this->request('GET', '/api/users');

        $body = ApiClient::json($response);
        self::assertSame(200, $response->status());
        self::assertSame(['data', 'meta'], array_keys($body));
        self::assertSame(['page' => 1, 'per_page' => 50, 'total' => 2], $body['meta']);
        self::assertSame(['id' => $id, ...self::ANA], $body['data'][0]);
        self::assertSame([$id, $this->adminId], array_column($body['data'], 'id'));
        self::assertSame(array_keys($body['data'][0]), array_keys($body['data'][1]));
    }

    /**
     * Las cuentas, por nombre: Ana, Berta, Carlos y Luisa, que hace el pedido.
     *
     * @param array<string, string> $query
     * @param list<string> $names
     * @param array<string, int> $meta
     */
    #[DataProvider('filters')]
    public function testFiltersAndPaginates(array $query, array $names, array $meta): void
    {
        self::$tables->insertUser(['full_name' => 'Ana']);
        self::$tables->insertUser([
            'full_name' => 'Berta',
            'email' => 'berta@example.com',
            'role' => 'administration',
        ]);
        self::$tables->insertUser([
            'full_name' => 'Carlos',
            'email' => 'carlos@example.com',
            'is_active' => false,
        ]);

        $response = $this->list($query);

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
        $meta = static fn (int $total, int $page = 1, int $perPage = 50): array
            => ['page' => $page, 'per_page' => $perPage, 'total' => $total];

        return [
            'role' => [['role' => 'professor'], ['Ana', 'Carlos'], $meta(2)],
            'active' => [['is_active' => 'true'], ['Ana', 'Berta', 'Luisa Vega'], $meta(3)],
            'inactive' => [['is_active' => 'false'], ['Carlos'], $meta(1)],
            'search' => [['q' => 'BERTA@'], ['Berta'], $meta(1)],
            'several' => [['role' => 'professor', 'is_active' => 'true', 'q' => 'a'], ['Ana'], $meta(1)],
            'no results' => [['q' => 'nadie'], [], $meta(0)],
            'page and size' => [['page' => '2', 'per_page' => '3'], ['Luisa Vega'], $meta(4, 2, 3)],
        ];
    }

    public function testInvalidFilters(): void
    {
        $response = $this->list([
            'role' => 'otro',
            'is_active' => '1',
            'q' => str_repeat('a', 151),
            'page' => '0',
            'per_page' => '101',
        ]);

        self::assertError(422, 'validation_failed', self::INVALID_DATA, $response, [
            'role' => 'Elija un rol válido.',
            'is_active' => 'Use true o false.',
            'q' => 'La búsqueda es muy larga. Use hasta 150 caracteres.',
            'page' => 'La página debe ser un número desde 1.',
            'per_page' => 'Use un número de 1 a 100.',
        ]);
    }

    /**
     * @param array<string, mixed>|null $body
     */
    #[DataProvider('routesWithId')]
    public function testMissingAccountIsNotFound(string $method, string $suffix, ?array $body): void
    {
        $sessionId = $this->admin->sessionId;

        // El último no cabe en un entero de PHP.
        foreach (['999', 'abc', '99999999999999999999'] as $id) {
            // Con abc se responde sin abrir la sesión, y ApiClient lo toma como
            // que la cookie se borró.
            $this->admin->sessionId = $sessionId;
            $response = $this->request($method, "/api/users/{$id}{$suffix}", $body);

            self::assertError(404, 'not_found', self::NOT_FOUND, $response);
        }
    }

    /**
     * @return array<string, array{string, string, array<string, mixed>|null}>
     */
    public static function routesWithId(): array
    {
        return [
            'show' => ['GET', '', null],
            'update' => ['PATCH', '', ['full_name' => 'Ana Rojas']],
            'reset password' => ['POST', '/password', null],
        ];
    }

    /**
     * Cada cuerpo daría 400, 422 o 409 en la cuenta del único administrador.
     */
    public function testNotFoundGoesBeforeOtherErrors(): void
    {
        foreach (['{mal', '[]', '{}', '{"role":"otro"}', '{"is_active":false}'] as $body) {
            $response = self::sendBody($this->admin, 'PATCH', self::MISSING_PATH, $body, $this->token);

            self::assertError(404, 'not_found', self::NOT_FOUND, $response);
        }
    }

    /**
     * Es el único administrador y todos piden desactivarlo, si se pueden leer:
     * el 400 y el 422 van antes que el 409.
     */
    public function testInvalidUpdateGoesBeforeLastAdmin(): void
    {
        $path = "/api/users/{$this->adminId}";
        $before = self::allUsers();
        $deactivate = '{"is_active":false}';

        self::assertError(
            400,
            'bad_request',
            self::MALFORMED,
            self::sendBody($this->admin, 'PATCH', $path, '{"is_active":false', $this->token),
        );
        self::assertError(
            400,
            'bad_request',
            'El pedido debe enviarse como application/json.',
            self::sendBody($this->admin, 'PATCH', $path, $deactivate, $this->token, 'text/plain'),
        );
        self::assertError(
            400,
            'bad_request',
            'Indique al menos un dato para cambiar.',
            $this->request('PATCH', $path, []),
        );
        self::assertError(
            422,
            'validation_failed',
            self::INVALID_DATA,
            $this->request('PATCH', $path, ['email' => 'persona', 'is_active' => false]),
            ['email' => 'El correo no es válido.'],
        );
        self::assertError(
            409,
            'last_admin',
            'Debe quedar al menos un administrador activo. Active o nombre a otro antes de hacer este cambio.',
            self::sendBody($this->admin, 'PATCH', $path, $deactivate, $this->token),
        );
        self::assertSame($before, self::allUsers());
    }

    public function testInvalidCreationSavesNothing(): void
    {
        $before = self::allUsers();

        self::assertError(
            400,
            'bad_request',
            self::MALFORMED,
            self::sendBody($this->admin, 'POST', '/api/users', '{mal', $this->token),
        );
        self::assertError(
            422,
            'validation_failed',
            self::INVALID_DATA,
            $this->request('POST', '/api/users', ['full_name' => '', 'email' => 'z@example.com', 'role' => 'otro']),
            ['full_name' => 'Escriba el nombre.', 'role' => 'Elija un rol válido.'],
        );
        self::assertError(
            422,
            'validation_failed',
            self::INVALID_DATA,
            $this->request('POST', '/api/users', [
                'full_name' => 'Persona Nueva',
                'email' => self::ADMIN_EMAIL,
                'role' => 'admin',
            ]),
            ['email' => 'Ya hay una cuenta con ese correo.'],
        );
        self::assertSame($before, self::allUsers());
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
    private function list(array $query): Response
    {
        return $this->admin->send(Request::create('GET', '/api/users', $query, ip: ApiClient::IP));
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function assertData(int $status, array $data, Response $response): void
    {
        self::assertSame(['data' => $data], ApiClient::json($response));
        self::assertSame($status, $response->status());
    }
}
