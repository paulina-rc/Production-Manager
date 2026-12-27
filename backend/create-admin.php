<?php

// Comando que crea el primer administrador o le devuelve el acceso a uno.
//
// Desde la raíz del proyecto:
//   php backend/create-admin.php --email=CORREO --name="NOMBRE"
//   php backend/create-admin.php --email=CORREO --recover

declare(strict_types=1);

use App\Auth\CreateAdminCommand;

// Un aviso de PHP puede citar datos de config.php, como el servidor de la base.
// Se trata como error, igual que en public/index.php, y CreateAdminCommand
// decide qué mostrar.
ini_set('display_errors', '0');
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    $isDeprecation = ($severity & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0;
    if ($isDeprecation || (error_reporting() & $severity) === 0) {
        return false;
    }

    throw new ErrorException($message, 0, $severity, $file, $line);
});

require __DIR__ . '/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    // En la web no se ve el código de salida: sin esto respondería 200.
    http_response_code(403);
}

exit((new CreateAdminCommand(
    __DIR__ . '/config.php',
    static fn (string $text) => file_put_contents('php://stdout', $text),
    static fn (string $text) => file_put_contents('php://stderr', $text),
))->run(PHP_SAPI, array_slice($_SERVER['argv'] ?? [], 1)));
