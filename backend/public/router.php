<?php

// Script de enrutamiento para el servidor de desarrollo de PHP (php -S), que no
// lee el .htaccess de Apache: hace lo mismo que sus reglas. No se usa en
// producción.
//
// Desde la raíz del proyecto, no desde backend/public:
//   php -S 127.0.0.1:8000 -t backend/public backend/public/router.php

declare(strict_types=1);

// Se corta en el primer ? igual que en Request. Se decodifica porque un nombre
// con espacios o tildes llega como %20 o %C3%B3.
$path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'], 2)[0]);

// Con false, php -S entrega el archivo tal cual. Se pide que sea un archivo y no
// una carpeta para que / también llegue a la API.
if (is_file(__DIR__ . $path)) {
    return false;
}

require __DIR__ . '/index.php';
