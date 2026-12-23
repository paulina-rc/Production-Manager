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
    // En el servidor siempre va en false.
    'debug' => false,
];
