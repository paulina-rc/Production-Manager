<?php

// Lista de rutas de la API: conecta cada ruta con el código que la atiende.

declare(strict_types=1);

use App\Config;
use App\Database\Connection;
use App\Http\Router;

return static function (Router $router, Connection $database, Config $config): void {
    // Cada módulo registra aquí sus rutas. Todavía no hay ninguna.
};
