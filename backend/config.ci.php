<?php

// Configuración de la API para las pruebas de integración del CI.
// El workflow la copia a backend/config.php. Las claves no son secretas: solo
// abren la base temporal que se crea en cada corrida y deben coincidir con el
// servicio "mariadb" de .github/workflows/ci.yml.

declare(strict_types=1);

return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'production_manager_test',
        'user' => 'test_user',
        'password' => 'test_password',
        'charset' => 'utf8mb4',
    ],
    'debug' => true,
];
