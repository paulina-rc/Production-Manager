<?php

// Comprueba qué pedidos exigen el token CSRF y cuándo se rechazan.

declare(strict_types=1);

namespace App\Tests\Unit\Auth;

use App\Auth\Csrf;
use App\Auth\Session;
use App\Http\ApiError;
use App\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Cada prueba va en su propio proceso porque usa una sesión real de PHP; el
 * motivo está en SessionTest.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CsrfTest extends TestCase
{
    private Session $session;

    protected function setUp(): void
    {
        session_save_path(sys_get_temp_dir());
        $this->session = new Session();
    }

    protected function tearDown(): void
    {
        // Borra el archivo que PHP creó en la carpeta temporal.
        $this->session->logOut();
    }

    public function testIssueSavesTokenInSession(): void
    {
        $token = $this->logIn();

        // 32 bytes en hexadecimal.
        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $token);
        self::assertSame($token, $this->session->csrfToken());
    }

    public function testNewTokenReplacesPrevious(): void
    {
        $old = $this->logIn();
        $new = Csrf::issue($this->session);

        self::assertNotSame($old, $new);
        self::assertTrue($this->passes('POST', '/api/products', $new));
        self::assertFalse($this->passes('POST', '/api/products', $old));
    }

    #[DataProvider('protectedMethods')]
    public function testAcceptsValidToken(string $method): void
    {
        $token = $this->logIn();

        self::assertTrue($this->passes($method, '/api/products', $token));
    }

    #[DataProvider('protectedMethods')]
    public function testRejectsMissingToken(string $method): void
    {
        $this->logIn();

        self::assertFalse($this->passes($method, '/api/products'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function protectedMethods(): array
    {
        return ['POST' => ['POST'], 'PATCH' => ['PATCH']];
    }

    #[DataProvider('wrongTokens')]
    public function testRejectsWrongToken(string $token): void
    {
        $this->logIn();

        self::assertFalse($this->passes('POST', '/api/products', $token));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function wrongTokens(): array
    {
        return [
            'same length' => [str_repeat('0', 64)],
            'shorter' => ['abc'],
            'longer' => [str_repeat('0', 100)],
            'empty' => [''],
        ];
    }

    #[DataProvider('tokensWithoutSessionToken')]
    public function testRejectsWhenSessionHasNoToken(?string $token): void
    {
        $this->session->logIn(4, 1);

        self::assertFalse($this->passes('POST', '/api/products', $token));
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function tokensWithoutSessionToken(): array
    {
        return ['missing' => [null], 'empty' => [''], 'any' => ['abc']];
    }

    public function testGetDoesNotNeedToken(): void
    {
        $this->logIn();

        self::assertTrue($this->passes('GET', '/api/products'));
    }

    public function testRequestWithoutSessionIsNotCheckedHere(): void
    {
        self::assertTrue($this->passes('POST', '/api/products'));
    }

    #[DataProvider('logInPaths')]
    public function testLogInRouteIsExemptEvenWithSession(string $path): void
    {
        $this->logIn();

        self::assertTrue($this->passes('POST', $path));
    }

    /**
     * El enrutador atiende las dos formas con la misma ruta.
     *
     * @return array<string, array{string}>
     */
    public static function logInPaths(): array
    {
        return ['exact' => ['/api/session'], 'trailing slash' => ['/api/session/']];
    }

    #[DataProvider('similarRoutes')]
    public function testOnlyLogInRouteIsExempt(string $method, string $path): void
    {
        $this->logIn();

        self::assertFalse($this->passes($method, $path));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function similarRoutes(): array
    {
        return [
            'log out' => ['POST', '/api/session/logout'],
            'log out with trailing slash' => ['POST', '/api/session/logout/'],
            // El enrutador quita una sola barra: esta ruta no existe.
            'two trailing slashes' => ['POST', '/api/session//'],
            'password' => ['POST', '/api/session/password'],
            'other method' => ['PATCH', '/api/session'],
        ];
    }

    private function logIn(): string
    {
        $this->session->logIn(4, 1);

        return Csrf::issue($this->session);
    }

    /**
     * Dice si el pedido pasa. Si no pasa, revisa que el error sea el del
     * contrato.
     */
    private function passes(string $method, string $path, ?string $token = null): bool
    {
        $headers = $token === null ? [] : ['X-CSRF-Token' => $token];

        try {
            Csrf::verify(Request::create($method, $path, headers: $headers), $this->session);
        } catch (ApiError $error) {
            self::assertSame(403, $error->status());
            self::assertSame(
                ['error' => [
                    'code' => 'csrf_invalid',
                    'message' => 'No se pudo verificar el pedido. Recargue la página e intente de nuevo.',
                ]],
                $error->toBody(),
            );

            return false;
        }

        return true;
    }
}
