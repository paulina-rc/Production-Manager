<?php

// Comprueba qué ruta atiende cada pedido y qué error sale cuando ninguna puede.

declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Http\ApiError;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use Closure;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Aquí la revisión de acceso siempre deja pasar: solo se prueba la elección de la
 * ruta.
 */
final class RouterTest extends TestCase
{
    public function testHandlerReceivesRequestAndParams(): void
    {
        $request = Request::create('GET', '/api/health');
        $received = null;
        $router = self::router();
        $router->get('/api/health', function (Request $request, array $params) use (&$received): Response {
            $received = [$request, $params];

            return Response::data('health');
        });

        self::assertSame('{"data":"health"}', $router->dispatch($request)->body());
        self::assertSame([$request, []], $received);
    }

    /**
     * @param array<string, string> $expected
     */
    #[DataProvider('pathsWithParams')]
    public function testParamsReachHandlerAsText(string $pattern, string $path, array $expected): void
    {
        $received = null;
        $router = self::router();
        $router->get($pattern, function (Request $request, array $params) use (&$received): Response {
            $received = $params;

            return Response::data(null);
        });

        $router->dispatch(Request::create('GET', $path));

        self::assertSame($expected, $received);
    }

    /**
     * @return array<string, array{string, string, array<string, string>}>
     */
    public static function pathsWithParams(): array
    {
        return [
            'id' => ['/api/productions/{id}', '/api/productions/12', ['id' => '12']],
            'name ending in _id' => ['/api/units/{unit_id}', '/api/units/3', ['unit_id' => '3']],
            'text' => ['/api/reports/{period}', '/api/reports/2026-12', ['period' => '2026-12']],
            'two params' => [
                '/api/reports/{period}/products/{product_id}',
                '/api/reports/2026-12/products/7',
                ['period' => '2026-12', 'product_id' => '7'],
            ],
        ];
    }

    #[DataProvider('pathsThatDoNotMatch')]
    public function testPathThatDoesNotMatchIsNotFound(string $pattern, string $path): void
    {
        $router = self::router();
        $router->get($pattern, static fn (): Response => self::fail('El pedido no debía llegar al handler.'));

        $error = self::dispatchError($router, 'GET', $path);

        self::assertSame(404, $error->status());
        self::assertSame('not_found', $error->errorCode());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function pathsThatDoNotMatch(): array
    {
        $cases = [
            'unknown path' => ['/api/health', '/api/unknown'],
            'text param with slash' => ['/api/reports/{period}', '/api/reports/2026/12'],
            'dot is not a wildcard' => ['/api/a.b', '/api/aXb'],
            'line break after fixed path' => ['/api/health', "/api/health\n"],
            'line break after id' => ['/api/productions/{id}', "/api/productions/12\n"],
        ];

        foreach (['id', 'unit_id'] as $name) {
            foreach (['abc', '12a', '-1', '1.5'] as $value) {
                $cases["{$name} with {$value}"] = ["/api/items/{{$name}}", "/api/items/{$value}"];
            }
        }

        return $cases;
    }

    public function testFirstRegisteredRouteWins(): void
    {
        $router = self::router();
        $router->get('/api/reports/summary', self::respond('fija'));
        $router->get('/api/reports/{period}', self::respond('parámetro'));

        self::assertSame('{"data":"fija"}', self::body($router, 'GET', '/api/reports/summary'));
        self::assertSame('{"data":"parámetro"}', self::body($router, 'GET', '/api/reports/2026-12'));
    }

    #[DataProvider('trailingSlashes')]
    public function testTrailingSlashIsIgnored(string $pattern, string $path): void
    {
        $router = self::router();
        $router->get($pattern, self::respond('ok'));

        self::assertSame('{"data":"ok"}', self::body($router, 'GET', $path));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function trailingSlashes(): array
    {
        return [
            'in request' => ['/api/health', '/api/health/'],
            'in pattern' => ['/api/health/', '/api/health'],
            'root' => ['/', '/'],
        ];
    }

    public function testEachMethodReachesItsHandler(): void
    {
        $router = self::router();
        $router->get('/api/productions', self::respond('lista'));
        $router->post('/api/productions', self::respond('crear'));

        self::assertSame('{"data":"lista"}', self::body($router, 'GET', '/api/productions'));
        self::assertSame('{"data":"crear"}', self::body($router, 'POST', '/api/productions'));
        self::assertMethodNotAllowed('GET, POST', $router, 'PATCH', '/api/productions');
    }

    public function testAllowHeaderIsSortedAndHasNoDuplicates(): void
    {
        $router = self::router();
        $router->post('/api/items/{id}', self::respond('crear'));
        $router->get('/api/items/{id}', self::respond('por id'));
        $router->get('/api/items/{name}', self::respond('por nombre'));

        self::assertMethodNotAllowed('GET, POST', $router, 'PATCH', '/api/items/12');
    }

    #[DataProvider('unsupportedMethods')]
    public function testUnsupportedMethodIsNotAllowed(string $method): void
    {
        $router = self::router();
        $router->get('/api/productions', self::respond('lista'));

        self::assertMethodNotAllowed('GET', $router, $method, '/api/productions');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsupportedMethods(): array
    {
        return ['HEAD' => ['HEAD'], 'PUT' => ['PUT'], 'DELETE' => ['DELETE']];
    }

    public function testHandlerMustReturnResponse(): void
    {
        $router = self::router();
        $router->get('/api/health', static fn (): string => 'texto');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('no devolvió un Response');

        $router->dispatch(Request::create('GET', '/api/health'));
    }

    public function testApiErrorFromHandlerIsNotChanged(): void
    {
        $error = ApiError::conflict();
        $router = self::router();
        $router->get('/api/health', static fn (): Response => throw $error);

        self::assertSame($error, self::dispatchError($router, 'GET', '/api/health'));
    }

    public function testSameMethodAndPatternCannotRepeat(): void
    {
        $router = self::router();
        $router->get('/api/health', self::respond('primera'));

        $this->expectException(LogicException::class);
        // InvalidArgumentException también es una LogicException; el mensaje
        // asegura que falla por la ruta repetida.
        $this->expectExceptionMessage('ya está registrada');

        $router->get('/api/health', self::respond('segunda'));
    }

    #[DataProvider('invalidPatterns')]
    public function testInvalidPatternIsRejected(string $pattern): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::router()->get($pattern, self::respond('ok'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidPatterns(): array
    {
        return [
            'no leading slash' => ['api/health'],
            'empty' => [''],
            'unclosed brace' => ['/api/items/{id'],
            'unopened brace' => ['/api/items/id}'],
            'uppercase name' => ['/api/items/{itemId}'],
            'name with hyphen' => ['/api/items/{item-id}'],
            'empty name' => ['/api/items/{}'],
            'repeated name' => ['/api/items/{id}/parts/{id}'],
        ];
    }

    private static function router(): Router
    {
        return new Router(static fn () => null);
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

    private static function assertMethodNotAllowed(string $allow, Router $router, string $method, string $path): void
    {
        $error = self::dispatchError($router, $method, $path);

        self::assertSame(405, $error->status());
        self::assertSame('method_not_allowed', $error->errorCode());
        self::assertSame(['Allow' => $allow], $error->headers());
    }
}
