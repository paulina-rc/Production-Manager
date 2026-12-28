<?php

// Comprueba que toda ruta de cuentas, también una nueva, sea solo para Admin.
//
// Lee la lista de rutas de routes.php; no usa la base.

declare(strict_types=1);

namespace App\Tests\Unit\Users;

use App\Auth\Access;
use App\Auth\Role;
use App\Auth\Session;
use App\Config;
use App\Http\Router;
use App\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class UserRoutesAccessTest extends TestCase
{
    private const BACKEND = __DIR__ . '/../../..';

    public function testEveryUserRouteIsOnlyForAdmin(): void
    {
        $routes = self::userRoutes();

        // Si la lista saliera incompleta, lo de abajo no probaría nada.
        foreach ([
            'GET /api/users',
            'POST /api/users',
            'GET /api/users/{id}',
            'PATCH /api/users/{id}',
            'POST /api/users/{id}/password',
        ] as $documented) {
            self::assertArrayHasKey($documented, $routes);
        }

        foreach ($routes as $name => $access) {
            self::assertFalse($access->isPublic, "{$name} es pública.");
            self::assertFalse($access->allowsPendingPassword, "{$name} permite una contraseña temporal pendiente.");
            self::assertSame(
                [Role::Admin],
                array_values(array_filter(Role::cases(), $access->allowsRole(...))),
                "{$name} no es solo para Admin.",
            );
        }
    }

    /**
     * El enrutador no da su lista de rutas, y no hace falta que la API la dé:
     * por eso se lee su propiedad privada.
     *
     * @return array<string, Access> Por "MÉTODO ruta".
     */
    private static function userRoutes(): array
    {
        $router = new Router(static fn () => null);
        $registerRoutes = require self::BACKEND . '/routes.php';
        // Solo se registran, así que no se conecta a ninguna base.
        $registerRoutes(
            $router,
            TestDatabase::unavailable(),
            Config::load(self::BACKEND . '/config.ci.php'),
            new Session(),
        );

        $found = [];

        foreach ((new ReflectionProperty($router, 'routes'))->getValue($router) as $route) {
            // Con la barra agregada, /api/users-algo no cuenta.
            if (str_starts_with($route['pattern'] . '/', '/api/users/')) {
                $found["{$route['method']} {$route['pattern']}"] = $route['access'];
            }
        }

        return $found;
    }
}
