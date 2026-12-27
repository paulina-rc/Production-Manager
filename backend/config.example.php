<?php

// Plantilla de la configuración de la API.
// Copiar a backend/config.php y completar; ese archivo no se sube a Git.

declare(strict_types=1);

return [
    'db' => [
        // Con 127.0.0.1 se usa siempre el puerto de abajo; con "localhost",
        // en Linux, PHP se conecta por un socket y lo ignora.
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => '',
        'user' => '',
        'password' => '',
        // utf8mb4 guarda cualquier carácter; el utf8 de MySQL no.
        'charset' => 'utf8mb4',
    ],
    // Esta sección es opcional: lo que falte toma el valor que se ve aquí.
    'session' => [
        'cookie_name' => 'pm_session',
        // Con true, la cookie solo viaja por HTTPS. Se pone en false únicamente
        // en desarrollo local, donde no hay HTTPS; en el servidor, siempre true.
        'cookie_secure' => true,
        // Minutos sin pedidos después de los cuales vence la sesión.
        'idle_minutes' => 30,
    ],
    // En el servidor siempre va en false.
    'debug' => false,
];
