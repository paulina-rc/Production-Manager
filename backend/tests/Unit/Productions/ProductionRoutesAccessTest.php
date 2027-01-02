<?php

// Comprueba quién puede usar las rutas de las producciones, también una nueva.
//
// Lee la lista de rutas de routes.php; no usa la base.

declare(strict_types=1);

namespace App\Tests\Unit\Productions;

use App\Auth\Access;
use App\Auth\Role;
use App\Auth\Session;
use App\Config;
use App\Http\Router;
use App\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class ProductionRoutesAccessTest extends TestCase
{
    private const BACKEND = __DIR__ . '/../../..';

    public function testEveryRoleUsesThem(): void
    {
        $routes = self::productionRoutes();

        self::assertSame(
            [
                'GET /api/productions',
                'POST /api/productions',
                'GET /api/productions/{id}',
                'PATCH /api/productions/{id}',
                'POST /api/productions/{id}/void',
                'GET /api/productions/{id}/history',
            ],
            array_keys($routes),
        );

        foreach ($routes as $name => $access) {
            self::assertFalse($access->isPublic, "{$name} es pública.");
            self::assertFalse($access->allowsPendingPassword, "{$name} permite una contraseña temporal pendiente.");
            // Qué producciones edita y anula cada rol se revisa en ProductionPolicyTest.
            self::assertSame(
                Role::cases(),
                array_values(array_filter(Role::cases(), $access->allowsRole(...))),
                "{$name} no tiene los roles que debe.",
            );
        }
    }

    /**
     * El enrutador no da su lista de rutas, y no hace falta que la API la dé:
     * por eso se lee su propiedad privada.
     *
     * @return array<string, Access> Por "MÉTODO ruta".
     */
    private static function productionRoutes(): array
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
            // Con la barra agregada, /api/productions-algo no cuenta.
            if (str_starts_with($route['pattern'] . '/', '/api/productions/')) {
                $found["{$route['method']} {$route['pattern']}"] = $route['access'];
            }
        }

        return $found;
    }
}
