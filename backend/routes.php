<?php

// Lista de rutas de la API: conecta cada ruta con el código que la atiende.

declare(strict_types=1);

use App\Config;
use App\Database\Connection;
use App\Http\Response;
use App\Http\Router;

return static function (Router $router, Connection $database, Config $config): void {
    // Cada módulo registra aquí sus rutas.

    // Le dice al monitoreo que la API está viva. No revisa la base ni pide
    // sesión: solo confirma que el servidor recibe y responde pedidos.
    $router->get('/api/health', static fn (): Response => Response::noContent());
};
