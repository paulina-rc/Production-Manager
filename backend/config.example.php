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
    // Límite de intentos de ingreso. También es opcional, con números enteros
    // de 1 en adelante.
    'login_limits' => [
        // Minutos hacia atrás en que se cuentan los ingresos fallidos. No sirve
        // pasar de 1440, porque los fallos se borran a las 24 horas.
        'window_minutes' => 15,
        // Fallos permitidos con el mismo correo desde la misma IP.
        'pair_max_failures' => 5,
        // Fallos permitidos desde la misma IP, con cualquier correo. Va más alto
        // porque todo el colegio puede salir a internet con una sola IP.
        'ip_max_failures' => 30,
    ],
    // En el servidor siempre va en false.
    'debug' => false,
];
