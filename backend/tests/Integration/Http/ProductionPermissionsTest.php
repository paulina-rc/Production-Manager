<?php

// Comprueba quién puede usar cada ruta de las producciones, que exijan el token
// CSRF y en qué orden se revisa un pedido.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php. Que también
// valga para una ruta nueva se revisa en
// Unit/Productions/ProductionRoutesAccessTest.php.

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Http\Response;
use App\Tests\Support\ProductionTables;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Todos los pedidos llevan datos válidos: si la revisión fallara, el cambio se
 * guardaría y la prueba lo vería. testEveryRoleCanUseEveryRoute() comprueba que
 * lo sean.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ProductionPermissionsTest extends CatalogApiTestCase
{
    private const PATH = '/api/productions';
    private const MALFORMED = 'El JSON del pedido está mal formado.';
    private const CSRF_INVALID = 'No se pudo verificar el pedido. Recargue la página e intente de nuevo.';

    private static ProductionTables $productions;

    private int $adminId;

    /** La registró Admin. */
    private int $id;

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
        // Las rutas usan la fecha real, y 2026 ya empezó.
        $this->sectionId = self::$catalogs->insertSection(['school_year' => 2026]);
        $this->id = $this->insertProduction($this->adminId);
    }

    protected function tearDown(): void
    {
        self::$productions->drop();
        parent::tearDown();
    }

    #[DataProvider('roles')]
    public function testEveryRoleCanUseEveryRoute(string $role): void
    {
        $userId = self::$tables->insertUser(['role' => $role]);
        $client = $this->client();
        $token = $client->logIn();

        foreach ($this->routes($this->insertProduction($userId)) as [$method, $path, $body]) {
            $response = $client->request($method, $path, $body, $token);

            self::assertStatus($method === 'POST' ? 201 : 200, $response, "{$method} {$path}");
        }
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

    #[DataProvider('editors')]
    public function testEditingTheOneOfAnotherPerson(string $role, int $status): void
    {
        self::$tables->insertUser(['role' => $role]);
        $client = $this->client();
        $token = $client->logIn();
        $before = self::saved();

        $response = $client->request('PATCH', self::PATH . "/{$this->id}", ['quantity' => '15'], $token);

        self::assertStatus($status, $response, $role);

        if ($status === 403) {
            self::assertError(403, 'forbidden', self::FORBIDDEN, $response);
            self::assertSame($before, self::saved());
        }
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function editors(): array
    {
        return [
            'admin' => ['admin', 200],
            'administration' => ['administration', 200],
            'professor' => ['professor', 403],
        ];
    }

    public function testWithoutSessionIsUnauthenticated(): void
    {
        $before = self::saved();

        foreach ($this->routes($this->id) as [$method, $path, $body]) {
            $response = $this->client()->request($method, $path, $body);

            self::assertStatus(401, $response, "{$method} {$path}");
            self::assertError(401, 'unauthenticated', self::UNAUTHENTICATED, $response);
        }

        self::assertSame($before, self::saved());
    }

    public function testMustChangeTemporaryPasswordFirst(): void
    {
        self::insertAdmin(['email' => 'pendiente@example.com', ...self::TEMPORARY]);
        $client = $this->client();
        $token = $client->logIn('pendiente@example.com');
        $before = self::saved();

        foreach ($this->routes($this->id) as [$method, $path, $body]) {
            $response = $client->request($method, $path, $body, $token);

            self::assertStatus(403, $response, "{$method} {$path}");
            self::assertError(403, 'password_change_required', self::CHANGE_REQUIRED, $response);
        }

        self::assertSame($before, self::saved());
    }

    public function testChangesNeedCsrfToken(): void
    {
        $client = $this->client();
        $client->logIn(self::ADMIN_EMAIL);
        $before = self::saved();

        foreach ($this->routes($this->id) as [$method, $path, $body]) {
            if ($method === 'GET') {
                continue;
            }

            foreach (['sin token' => null, 'con otro token' => str_repeat('0', 64)] as $case => $token) {
                $response = $client->request($method, $path, $body, $token);

                self::assertStatus(403, $response, "{$method} {$path} {$case}");
                self::assertError(403, 'csrf_invalid', self::CSRF_INVALID, $response);
            }
        }

        self::assertSame($before, self::saved());
    }

    /**
     * Primero 404, después 403 y al final 400 o 422.
     */
    public function testOrderOfTheChecks(): void
    {
        $ownId = $this->insertProduction(self::$tables->insertUser());
        $client = $this->client();
        $token = $client->logIn();
        $before = self::saved();
        $send = static fn (int $id, string $body): Response
            => self::sendBody($client, 'PATCH', self::PATH . "/{$id}", $body, $token);

        foreach (['{mal', '{}', '{"quantity":"x"}'] as $body) {
            self::assertError(404, 'not_found', self::NOT_FOUND, $send(999, $body));
            self::assertError(403, 'forbidden', self::FORBIDDEN, $send($this->id, $body));
        }

        self::assertError(400, 'bad_request', self::MALFORMED, $send($ownId, '{mal'));
        self::assertError(400, 'bad_request', 'Indique al menos un dato para cambiar.', $send($ownId, '{}'));
        self::assertError(422, 'validation_failed', self::INVALID_DATA, $send($ownId, '{"quantity":"x"}'), [
            'quantity' => 'Escriba un número, con punto para los decimales.',
        ]);
        self::assertError(
            400,
            'bad_request',
            self::MALFORMED,
            self::sendBody($client, 'POST', self::PATH, '{mal', $token),
        );
        self::assertSame($before, self::saved());
    }

    public function testMissingIdIsNotFound(): void
    {
        $client = $this->client();
        $token = $client->logIn(self::ADMIN_EMAIL);
        $sessionId = $client->sessionId;

        // El último no cabe en un entero de PHP.
        foreach (['999', 'abc', '99999999999999999999'] as $id) {
            foreach (['GET' => null, 'PATCH' => ['quantity' => '15']] as $method => $body) {
                // Con abc se responde sin abrir la sesión, y ApiClient lo toma
                // como que la cookie se borró.
                $client->sessionId = $sessionId;
                $response = $client->request($method, self::PATH . "/{$id}", $body, $token);

                self::assertError(404, 'not_found', self::NOT_FOUND, $response);
            }
        }
    }

    public function testOtherMethodsAreNotAllowed(): void
    {
        $client = $this->client();
        $token = $client->logIn(self::ADMIN_EMAIL);
        $sessionId = $client->sessionId;
        $before = self::saved();
        $allowed = [self::PATH => 'GET, POST', self::PATH . "/{$this->id}" => 'GET, PATCH'];

        foreach ($allowed as $path => $methods) {
            foreach (['DELETE', 'PUT'] as $method) {
                // El 405 sale sin abrir la sesión, y ApiClient lo toma como que
                // la cookie se borró.
                $client->sessionId = $sessionId;
                $response = $client->request($method, $path, ['quantity' => '15'], $token);

                self::assertError(405, 'method_not_allowed', 'Esta acción no está disponible.', $response);
                self::assertSame($methods, $response->headers()['Allow'] ?? null);
            }
        }

        self::assertSame($before, self::saved());
    }

    /**
     * Las cuatro rutas.
     *
     * @return list<array{string, string, array<string, mixed>|null}>
     */
    private function routes(int $id): array
    {
        $production = [
            // Un martes ya pasado.
            'production_date' => '2026-12-01',
            'product_id' => $this->productId,
            'section_id' => $this->sectionId,
            'quantity' => '12.50',
            'raw_materials' => 'Materia prima de ejemplo',
            'processed_by' => $this->adminId,
        ];

        return [
            ['GET', self::PATH, null],
            ['POST', self::PATH, $production],
            ['GET', self::PATH . "/{$id}", null],
            ['PATCH', self::PATH . "/{$id}", ['quantity' => '15']],
        ];
    }

    private function insertProduction(int $registeredBy): int
    {
        return self::$productions->insertProduction([
            'production_date' => '2026-12-01',
            'product_id' => $this->productId,
            'section_id' => $this->sectionId,
            'unit_id' => $this->unitId,
            'registered_by' => $registeredBy,
            'processed_by' => $this->adminId,
        ]);
    }

    /**
     * @return array<string, list<array<string, mixed>>> Las filas de cada tabla.
     */
    private static function saved(): array
    {
        return [
            'productions' => self::$productions->productions(),
            'change_log' => self::$productions->changeLog(),
        ];
    }

    /**
     * assertError() no dice qué ruta falló, y aquí se revisan varias en una
     * misma prueba.
     */
    private static function assertStatus(int $status, Response $response, string $route): void
    {
        self::assertSame($status, $response->status(), "{$route}: {$response->body()}");
    }
}
