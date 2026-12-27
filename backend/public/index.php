<?php

// Entrada de la API: todos los pedidos pasan por aquí.

declare(strict_types=1);

use App\Auth\DatabaseAccountRepository;
use App\Auth\Guard;
use App\Auth\Session;
use App\Config;
use App\Database\Connection;
use App\Http\ErrorHandler;
use App\Http\Request;
use App\Http\Router;

// Un aviso de PHP impreso dentro de la respuesta dañaría el JSON y mostraría
// detalles internos.
ini_set('display_errors', '0');

// Sin esto, la traza de un error incluye los argumentos de cada función, y una
// contraseña podría quedar escrita en el registro del servidor.
ini_set('zend.exception_ignore_args', '1');

// Un aviso o una advertencia indica que algo salió mal: se trata como error
// para que no se siga trabajando con un dato dañado.
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    // Se dejan al manejo normal de PHP, que los anota si está configurado así:
    // - lo que el código silenció a propósito con @;
    // - lo obsoleto, que todavía funciona. Si fallara, actualizar PHP en el
    //   servidor podría detener toda la API.
    $isDeprecation = ($severity & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0;
    if ($isDeprecation || (error_reporting() & $severity) === 0) {
        return false;
    }

    throw new ErrorException($message, 0, $severity, $file, $line);
});

require dirname(__DIR__) . '/bootstrap.php';

// Va en una función para no dejar variables globales.
(static function (): void {
    // Queda fuera del try porque el catch lo necesita, y crearlo no lee nada
    // que pueda fallar.
    $errors = new ErrorHandler(error_log(...));

    try {
        $backend = dirname(__DIR__);
        $request = Request::fromGlobals();
        $config = Config::load($backend . '/config.php');
        $database = Connection::fromConfig($config);
        $session = new Session($config->session());
        $guard = new Guard($session, new DatabaseAccountRepository($database));
        $router = new Router($guard->authorize(...));

        $registerRoutes = require $backend . '/routes.php';
        $registerRoutes($router, $database, $config, $session);

        $router->dispatch($request)->send();
    } catch (Throwable $error) {
        $errors->respond($error)->send();
    }
})();
