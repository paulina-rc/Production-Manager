<?php

// Comprueba cuándo revisa el enrutador el acceso y qué recibe cada ruta.

declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Auth\Access;
use App\Auth\Role;
use App\Auth\User;
use App\Http\ApiError;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * La revisión de acceso es falsa; la real está en GuardTest.
 */
final class RouterAccessTest extends TestCase
{
    #[DataProvider('unmatchedRequests')]
    public function testUnmatchedRequestFailsBeforeCheckingAccess(string $method, string $path, int $status): void
    {
        $router = new Router(static fn () => self::fail('No se debía revisar el acceso.'));
        $router->get('/api/products', self::respond('lista'));

        self::assertSame($status, self::dispatchError($router, $method, $path)->status());
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function unmatchedRequests(): array
    {
        return [
            'not found' => ['GET', '/api/unknown', 404],
            'method not allowed' => ['POST', '/api/products', 405],
        ];
    }

    public function testHandlerDoesNotRunWhenAccessIsDenied(): void
    {
        $error = ApiError::forbidden();
        $router = new Router(static fn () => throw $error);
        $router->get('/api/products', static fn (): Response => self::fail('El pedido no debía llegar al handler.'));

        self::assertSame($error, self::dispatchError($router, 'GET', '/api/products'));
    }

    public function testRouteWithoutAccessRequiresSession(): void
    {
        $received = [];
        $router = new Router(function (Request $request, Access $access) use (&$received): ?User {
            $received[] = $access;

            return null;
        });
        $router->get('/api/products', self::respond('lista'));
        $router->post('/api/products', self::respond('crear'));
        $router->patch('/api/products', self::respond('editar'));

        foreach (['GET', 'POST', 'PATCH'] as $method) {
            self::body($router, $method, '/api/products');
        }

        // assertEquals compara el contenido: son objetos distintos.
        self::assertEquals(array_fill(0, 3, Access::authenticated()), $received);
    }

    public function testHandlerReceivesUser(): void
    {
        $user = new User(4, 'Ana Mora', 'ana@example.com', Role::Admin, false);
        $received = null;
        $router = new Router(static fn (): User => $user);
        $router->get('/api/products', function (Request $request, array $params, User $user) use (&$received) {
            $received = $user;

            return Response::data(null);
        });

        self::body($router, 'GET', '/api/products');

        self::assertSame($user, $received);
    }

    private static function respond(string $data): Closure
    {
        return static fn (): Response => Response::data($data);
    }

    private static function body(Router $router, string $method, string $path): string
    {
        return $router->dispatch(Request::create($method, $path))->body();
    }

    private static function dispatchError(Router $router, string $method, string $path): ApiError
    {
        try {
            $router->dispatch(Request::create($method, $path));
        } catch (ApiError $error) {
            return $error;
        }

        self::fail('Se esperaba un ApiError.');
    }
}
