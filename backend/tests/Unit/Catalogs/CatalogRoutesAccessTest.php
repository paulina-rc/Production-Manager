<?php

// Comprueba quién puede usar cada ruta de los catálogos, también una nueva.
//
// Lee la lista de rutas de routes.php; no usa la base.

declare(strict_types=1);

namespace App\Tests\Unit\Catalogs;

use App\Auth\Access;
use App\Auth\Role;
use App\Auth\Session;
use App\Config;
use App\Http\Router;
use App\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class CatalogRoutesAccessTest extends TestCase
{
    private const BACKEND = __DIR__ . '/../../..';
    private const CATALOGS = ['/api/units', '/api/products', '/api/sections'];

    public function testEveryRoleReadsAndOnlyAdminWrites(): void
    {
        $routes = self::catalogRoutes();

        // Si la lista saliera incompleta, lo de abajo no probaría nada.
        foreach (self::CATALOGS as $path) {
            foreach (["GET {$path}", "POST {$path}", "GET {$path}/{id}", "PATCH {$path}/{id}"] as $documented) {
                self::assertArrayHasKey($documented, $routes);
            }
        }

        foreach ($routes as $name => $access) {
            self::assertFalse($access->isPublic, "{$name} es pública.");
            self::assertFalse($access->allowsPendingPassword, "{$name} permite una contraseña temporal pendiente.");
            self::assertSame(
                str_starts_with($name, 'GET ') ? Role::cases() : [Role::Admin],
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
    private static function catalogRoutes(): array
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
            foreach (self::CATALOGS as $path) {
                // Con la barra agregada, /api/units-algo no cuenta.
                if (str_starts_with($route['pattern'] . '/', "{$path}/")) {
                    $found["{$route['method']} {$route['pattern']}"] = $route['access'];
                }
            }
        }

        return $found;
    }
}
