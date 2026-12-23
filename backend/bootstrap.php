<?php

// Arranque común de la API, los scripts y las pruebas.

declare(strict_types=1);

// Carga las clases sin Composer, porque el servidor no lo tiene:
// App\Http\Router está en src/Http/Router.php.
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }

    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen('App\\'))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

// Todo se guarda y se compara en UTC, sin depender de cómo esté configurado
// el servidor. La pantalla lo muestra en hora de Costa Rica.
date_default_timezone_set('UTC');
