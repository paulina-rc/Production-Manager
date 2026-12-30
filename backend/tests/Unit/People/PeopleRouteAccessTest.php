<?php

// Comprueba quién puede usar las rutas de las personas, también una nueva.
//
// Lee la lista de rutas de routes.php; no usa la base.

declare(strict_types=1);

namespace App\Tests\Unit\People;

use App\Auth\Access;
use App\Auth\Role;
use App\Auth\Session;
use App\Config;
use App\Http\Router;
use App\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class PeopleRouteAccessTest extends TestCase
{
    private const BACKEND = __DIR__ . '/../../..';

    public function testEveryRoleReadsAndNobodyWrites(): void
    {
        $routes = self::peopleRoutes();

        // Las cuentas se cambian en /api/users, que es solo para Admin.
        self::assertSame(['GET /api/people'], array_keys($routes));

        $access = $routes['GET /api/people'];
        self::assertFalse($access->isPublic);
        self::assertFalse($access->allowsPendingPassword);
        self::assertSame(Role::cases(), array_values(array_filter(Role::cases(), $access->allowsRole(...))));
    }

    /**
     * El enrutador no da su lista de rutas, y no hace falta que la API la dé:
     * por eso se lee su propiedad privada.
     *
     * @return array<string, Access> Por "MÉTODO ruta".
     */
    private static function peopleRoutes(): array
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
            // Con la barra agregada, /api/people-algo no cuenta.
            if (str_starts_with($route['pattern'] . '/', '/api/people/')) {
                $found["{$route['method']} {$route['pattern']}"] = $route['access'];
            }
        }

        return $found;
    }
}
