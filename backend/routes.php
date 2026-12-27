<?php

// Lista de rutas de la API: conecta cada ruta con el código que la atiende.

declare(strict_types=1);

use App\Auth\Access;
use App\Config;
use App\Database\Connection;
use App\Http\Response;
use App\Http\Router;

return static function (Router $router, Connection $database, Config $config): void {
    // Cada módulo registra aquí sus rutas y el acceso que exige cada una. Sin
    // Access, una ruta exige sesión; la que es pública lo dice.

    // Le dice al monitoreo que la API está viva: solo confirma que el servidor
    // recibe y responde pedidos. Sin cookie de sesión no consulta la base.
    $router->get('/api/health', static fn (): Response => Response::noContent(), Access::public());
};
