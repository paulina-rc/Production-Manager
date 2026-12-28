<?php

// Comprueba quién puede usar cada ruta de cuentas y que exija el token CSRF.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php. Que toda
// ruta de cuentas sea solo para Admin se revisa en
// Unit/Users/UserRoutesAccessTest.php.

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Todos los pedidos llevan datos válidos: si la revisión fallara, el cambio se
 * guardaría y la prueba lo vería.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class UserPermissionsTest extends UserApiTestCase
{
    private const CSRF_INVALID = 'No se pudo verificar el pedido. Recargue la página e intente de nuevo.';

    private string $userPath;

    protected function setUp(): void
    {
        parent::setUp();
        self::insertAdmin();
        $this->userPath = '/api/users/' . self::$tables->insertUser(['email' => 'otra@example.com']);
    }

    /**
     * @param array<string, mixed>|null $body
     */
    #[DataProvider('routes')]
    public function testWithoutSessionIsUnauthenticated(string $method, string $path, ?array $body): void
    {
        $before = self::allUsers();

        $response = $this->client()->request($method, $this->path($path), $body);

        self::assertError(401, 'unauthenticated', self::UNAUTHENTICATED, $response);
        self::assertSame($before, self::allUsers());
    }

    /**
     * @param array<string, mixed>|null $body
     */
    #[DataProvider('routes')]
    public function testOtherRolesAreForbidden(string $method, string $path, ?array $body): void
    {
        foreach (['professor', 'administration'] as $role) {
            self::$tables->insertUser(['email' => "{$role}@example.com", 'role' => $role]);
            $client = $this->client();
            $token = $client->logIn("{$role}@example.com");
            $before = self::allUsers();

            $response = $client->request($method, $this->path($path), $body, $token);

            self::assertError(403, 'forbidden', self::FORBIDDEN, $response);
            self::assertSame($before, self::allUsers());
        }
    }

    /**
     * @param array<string, mixed>|null $body
     */
    #[DataProvider('routes')]
    public function testAdminMustChangeTemporaryPasswordFirst(string $method, string $path, ?array $body): void
    {
        self::insertAdmin(['email' => 'pendiente@example.com', ...self::TEMPORARY]);
        $client = $this->client();
        $token = $client->logIn('pendiente@example.com');
        $before = self::allUsers();

        $response = $client->request($method, $this->path($path), $body, $token);

        self::assertError(403, 'password_change_required', self::CHANGE_REQUIRED, $response);
        self::assertSame($before, self::allUsers());
    }

    /**
     * @param array<string, mixed>|null $body
     */
    #[DataProvider('writingRoutes')]
    public function testAdminNeedsCsrfToken(string $method, string $path, ?array $body): void
    {
        $client = $this->client();
        $client->logIn(self::ADMIN_EMAIL);
        $before = self::allUsers();

        foreach (['missing' => null, 'wrong' => str_repeat('0', 64)] as $token) {
            $response = $client->request($method, $this->path($path), $body, $token);

            self::assertError(403, 'csrf_invalid', self::CSRF_INVALID, $response);
            self::assertSame($before, self::allUsers());
        }
    }

    /**
     * @return array<string, array{string, string, array<string, mixed>|null}>
     */
    public static function routes(): array
    {
        return [
            'list' => ['GET', '/api/users', null],
            'show' => ['GET', '{user}', null],
            ...self::writingRoutes(),
        ];
    }

    /**
     * @return array<string, array{string, string, array<string, mixed>|null}>
     */
    public static function writingRoutes(): array
    {
        $new = ['full_name' => 'Persona Nueva', 'email' => 'nueva@example.com', 'role' => 'admin'];

        return [
            'create' => ['POST', '/api/users', $new],
            'update' => ['PATCH', '{user}', ['role' => 'admin']],
            'reset password' => ['POST', '{user}/password', null],
        ];
    }

    #[DataProvider('allowedMethods')]
    public function testOtherMethodsAreNotAllowed(string $path, string $allowed): void
    {
        $client = $this->client();
        $token = $client->logIn(self::ADMIN_EMAIL);
        $before = self::allUsers();

        $sessionId = $client->sessionId;

        foreach (['DELETE', 'PUT'] as $method) {
            // El 405 sale sin abrir la sesión, y ApiClient lo toma como que la
            // cookie se borró.
            $client->sessionId = $sessionId;
            $response = $client->request($method, $this->path($path), ['is_active' => false], $token);

            self::assertError(405, 'method_not_allowed', 'Esta acción no está disponible.', $response);
            self::assertSame($allowed, $response->headers()['Allow'] ?? null);
            self::assertSame($before, self::allUsers());
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function allowedMethods(): array
    {
        return [
            'accounts' => ['/api/users', 'GET, POST'],
            'one account' => ['{user}', 'GET, PATCH'],
            'password' => ['{user}/password', 'POST'],
        ];
    }

    /**
     * El id se conoce solo después de crear la cuenta.
     */
    private function path(string $path): string
    {
        return str_replace('{user}', $this->userPath, $path);
    }
}
