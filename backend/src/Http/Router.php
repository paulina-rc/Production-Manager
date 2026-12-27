<?php

// Enrutador: decide qué función atiende cada pedido según su método y su ruta.

declare(strict_types=1);

namespace App\Http;

use App\Auth\Access;
use App\Auth\User;
use Closure;
use InvalidArgumentException;
use LogicException;

/**
 * Guarda las rutas de la API y le pasa cada pedido a la que corresponde.
 *
 * Solo hay GET, POST y PATCH porque en este sistema nada se borra ni se
 * reemplaza entero: ver docs/api/convenciones.md.
 *
 * Cada ruta declara el acceso que exige; si no lo declara, exige sesión. El
 * handler recibe, después del pedido y los parámetros, a la persona que lo hace.
 *
 * No atrapa errores: los ApiError y las demás excepciones suben hasta el punto
 * de entrada, el único lugar que las convierte en respuestas.
 */
final class Router
{
    /**
     * @var list<array{method: string, pattern: string, regex: string, names: list<string>, handler: callable, access: Access}>
     */
    private array $routes = [];

    /**
     * Pide la revisión de acceso para que no se pueda armar un enrutador que
     * olvide hacerla. La API pasa Guard::authorize().
     *
     * @param Closure(Request, Access): (User|null) $authorize Lanza un ApiError
     *     si el pedido no puede continuar.
     */
    public function __construct(private readonly Closure $authorize)
    {
    }

    /**
     * @param callable(Request, array<string, string>, User|null): Response $handler
     * @param Access|null $access Con null, exige sesión.
     */
    public function get(string $pattern, callable $handler, ?Access $access = null): void
    {
        $this->add('GET', $pattern, $handler, $access);
    }

    /**
     * @param callable(Request, array<string, string>, User|null): Response $handler
     * @param Access|null $access Con null, exige sesión.
     */
    public function post(string $pattern, callable $handler, ?Access $access = null): void
    {
        $this->add('POST', $pattern, $handler, $access);
    }

    /**
     * @param callable(Request, array<string, string>, User|null): Response $handler
     * @param Access|null $access Con null, exige sesión.
     */
    public function patch(string $pattern, callable $handler, ?Access $access = null): void
    {
        $this->add('PATCH', $pattern, $handler, $access);
    }

    /**
     * Gana la primera ruta registrada que coincide. Por eso una ruta fija, como
     * /api/products/summary, va antes que /api/products/{name}.
     *
     * @throws ApiError 404 si la ruta no existe; 405 si existe con otro método.
     */
    public function dispatch(Request $request): Response
    {
        $path = self::withoutTrailingSlash($request->path());
        $allowedMethods = [];

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path, $matches) !== 1) {
                continue;
            }

            if ($route['method'] !== $request->method()) {
                $allowedMethods[] = $route['method'];
                continue;
            }

            // El primer elemento es la ruta completa; los demás, los parámetros.
            $params = array_combine($route['names'], array_slice($matches, 1));

            return $this->run($route, $request, $params);
        }

        if ($allowedMethods === []) {
            throw ApiError::notFound();
        }

        $allowedMethods = array_unique($allowedMethods);
        sort($allowedMethods);

        throw ApiError::methodNotAllowed($allowedMethods);
    }

    private function add(string $method, string $pattern, callable $handler, ?Access $access): void
    {
        if (!str_starts_with($pattern, '/')) {
            throw new InvalidArgumentException("La ruta \"{$pattern}\" debe empezar con \"/\".");
        }

        // Igual que en dispatch(): si no, una ruta registrada con barra final
        // nunca coincidiría.
        $pattern = self::withoutTrailingSlash($pattern);

        // La segunda nunca se usaría, porque gana la primera. Es mejor que
        // falle al arrancar que buscar después por qué no responde.
        foreach ($this->routes as $route) {
            if ($route['method'] === $method && $route['pattern'] === $pattern) {
                throw new LogicException("La ruta {$method} {$pattern} ya está registrada.");
            }
        }

        // Se compila aquí para que un patrón mal escrito falle al arrancar y no
        // cuando alguien hace un pedido.
        [$regex, $names] = self::compile($pattern);

        $this->routes[] = [
            'method' => $method,
            'pattern' => $pattern,
            'regex' => $regex,
            'names' => $names,
            'handler' => $handler,
            'access' => $access ?? Access::authenticated(),
        ];
    }

    /**
     * @param array{method: string, pattern: string, handler: callable, access: Access, ...} $route
     * @param array<string, string> $params
     */
    private function run(array $route, Request $request, array $params): Response
    {
        // Aquí ya se sabe qué ruta es y todavía no se ejecutó nada.
        $user = ($this->authorize)($request, $route['access']);
        $response = ($route['handler'])($request, $params, $user);

        // Es un error del programa y no del cliente, así que no es un ApiError.
        if (!$response instanceof Response) {
            throw new LogicException("La ruta {$route['method']} {$route['pattern']} no devolvió un Response.");
        }

        return $response;
    }

    /**
     * Convierte /api/products/{id} en una expresión regular y la lista de
     * nombres de sus parámetros.
     *
     * @return array{string, list<string>}
     */
    private static function compile(string $pattern): array
    {
        // Quedan alternados: texto fijo en las posiciones pares y nombres en
        // las impares.
        $parts = preg_split('~\{([^{}]*)\}~', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE);
        $regex = '';
        $names = [];

        foreach ($parts as $index => $part) {
            if ($index % 2 === 0) {
                if (strpbrk($part, '{}') !== false) {
                    throw new InvalidArgumentException("La ruta \"{$pattern}\" tiene una llave sin pareja.");
                }

                // Sin escapar, un punto en la ruta aceptaría cualquier carácter.
                $regex .= preg_quote($part, '~');
                continue;
            }

            if (preg_match('~\A[a-z0-9_]+\z~', $part) !== 1) {
                throw new InvalidArgumentException(
                    "El parámetro \"{$part}\" de la ruta \"{$pattern}\" solo puede llevar "
                    . 'letras minúsculas, números y guion bajo.',
                );
            }

            // Con el nombre repetido, un valor taparía al otro.
            if (in_array($part, $names, true)) {
                throw new InvalidArgumentException("La ruta \"{$pattern}\" repite el parámetro \"{$part}\".");
            }

            $names[] = $part;
            $regex .= self::isId($part) ? '([0-9]+)' : '([^/]+)';
        }

        // \A y \z en vez de ^ y $, porque $ acepta un salto de línea al final.
        return ["~\\A{$regex}\\z~", $names];
    }

    /**
     * Un id que no es un número no puede existir: se responde 404 sin llegar a
     * consultar la base.
     */
    private static function isId(string $name): bool
    {
        return $name === 'id' || str_ends_with($name, '_id');
    }

    /**
     * Es pública para que quien compare rutas, como Csrf, use la misma regla:
     * se ignora una sola barra final.
     */
    public static function withoutTrailingSlash(string $path): string
    {
        return $path !== '/' && str_ends_with($path, '/') ? substr($path, 0, -1) : $path;
    }
}
