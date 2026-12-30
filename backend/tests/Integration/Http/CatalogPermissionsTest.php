<?php

// Comprueba quién puede usar cada ruta de los catálogos y que exijan el token
// CSRF.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php. Que también
// valga para una ruta nueva se revisa en
// Unit/Catalogs/CatalogRoutesAccessTest.php.

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Http\Response;
use App\Tests\Support\ProductionTables;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Todos los pedidos llevan datos válidos: si la revisión fallara, el cambio se
 * guardaría y la prueba lo vería. testAdminCanUseEveryRoute() comprueba que lo
 * sean.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CatalogPermissionsTest extends CatalogApiTestCase
{
    private const CSRF_INVALID = 'No se pudo verificar el pedido. Recargue la página e intente de nuevo.';

    protected function setUp(): void
    {
        parent::setUp();
        // Los productos y las secciones cuentan sus producciones. La borra
        // CatalogTables::drop().
        (new ProductionTables(self::$connection))->create();
    }

    public function testAdminCanUseEveryRoute(): void
    {
        $client = $this->client();
        $token = $client->logIn(self::ADMIN_EMAIL);

        foreach ($this->routes() as [$method, $path, $body]) {
            $response = $client->request($method, $path, $body, $token);

            self::assertStatus($method === 'POST' ? 201 : 200, $response, "{$method} {$path}");
        }
    }

    public function testWithoutSessionIsUnauthenticated(): void
    {
        $before = self::allCatalogs();

        foreach ($this->routes() as [$method, $path, $body]) {
            $response = $this->client()->request($method, $path, $body);

            self::assertStatus(401, $response, "{$method} {$path}");
            self::assertError(401, 'unauthenticated', self::UNAUTHENTICATED, $response);
        }

        self::assertSame($before, self::allCatalogs());
    }

    #[DataProvider('otherRoles')]
    public function testOtherRolesOnlyRead(string $role): void
    {
        self::$tables->insertUser(['role' => $role]);
        $client = $this->client();
        $token = $client->logIn();
        $before = self::allCatalogs();

        foreach ($this->routes() as [$method, $path, $body]) {
            $response = $client->request($method, $path, $body, $token);

            self::assertStatus($method === 'GET' ? 200 : 403, $response, "{$method} {$path}");

            if ($method !== 'GET') {
                self::assertError(403, 'forbidden', self::FORBIDDEN, $response);
            }
        }

        self::assertSame($before, self::allCatalogs());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function otherRoles(): array
    {
        return ['professor' => ['professor'], 'administration' => ['administration']];
    }

    public function testAdminMustChangeTemporaryPasswordFirst(): void
    {
        self::insertAdmin(['email' => 'pendiente@example.com', ...self::TEMPORARY]);
        $client = $this->client();
        $token = $client->logIn('pendiente@example.com');
        $before = self::allCatalogs();

        foreach ($this->routes() as [$method, $path, $body]) {
            $response = $client->request($method, $path, $body, $token);

            self::assertStatus(403, $response, "{$method} {$path}");
            self::assertError(403, 'password_change_required', self::CHANGE_REQUIRED, $response);
        }

        self::assertSame($before, self::allCatalogs());
    }

    public function testAdminNeedsCsrfToken(): void
    {
        $client = $this->client();
        $client->logIn(self::ADMIN_EMAIL);
        $before = self::allCatalogs();

        foreach ($this->routes() as [$method, $path, $body]) {
            if ($method === 'GET') {
                continue;
            }

            foreach (['sin token' => null, 'con otro token' => str_repeat('0', 64)] as $case => $token) {
                $response = $client->request($method, $path, $body, $token);

                self::assertStatus(403, $response, "{$method} {$path} {$case}");
                self::assertError(403, 'csrf_invalid', self::CSRF_INVALID, $response);
            }
        }

        self::assertSame($before, self::allCatalogs());
    }

    public function testOtherMethodsAreNotAllowed(): void
    {
        $client = $this->client();
        $token = $client->logIn(self::ADMIN_EMAIL);
        $sessionId = $client->sessionId;
        $before = self::allCatalogs();

        foreach (array_unique(array_column($this->routes(), 1)) as $path) {
            foreach (['DELETE', 'PUT'] as $method) {
                // El 405 sale sin abrir la sesión, y ApiClient lo toma como que
                // la cookie se borró.
                $client->sessionId = $sessionId;
                $response = $client->request($method, $path, ['is_active' => false], $token);

                self::assertStatus(405, $response, "{$method} {$path}");
                self::assertError(405, 'method_not_allowed', 'Esta acción no está disponible.', $response);
                self::assertSame(
                    preg_match('/\d$/', $path) === 1 ? 'GET, PATCH' : 'GET, POST',
                    $response->headers()['Allow'] ?? null,
                );
            }
        }

        self::assertSame($before, self::allCatalogs());
    }

    /**
     * Las 12 rutas. No es un proveedor de datos porque los ids se conocen
     * después de crear cada elemento.
     *
     * @return list<array{string, string, array<string, mixed>|null}>
     */
    private function routes(): array
    {
        $unit = ['name' => 'Gramo', 'symbol' => 'g', 'allows_decimals' => true];
        $product = ['name' => 'Producto nuevo', 'default_unit_id' => $this->unitId];
        // 2026 siempre se acepta: las rutas usan la fecha real.
        $section = ['name' => '10-3', 'school_year' => 2026];

        return [
            ['GET', '/api/units', null],
            ['POST', '/api/units', $unit],
            ['GET', "/api/units/{$this->unitId}", null],
            ['PATCH', "/api/units/{$this->unitId}", ['name' => 'Kilo']],
            ['GET', '/api/products', null],
            ['POST', '/api/products', $product],
            ['GET', "/api/products/{$this->productId}", null],
            ['PATCH', "/api/products/{$this->productId}", ['name' => 'Producto corregido']],
            ['GET', '/api/sections', null],
            ['POST', '/api/sections', $section],
            ['GET', "/api/sections/{$this->sectionId}", null],
            ['PATCH', "/api/sections/{$this->sectionId}", ['name' => '11-1']],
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
