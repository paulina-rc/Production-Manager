<?php

// Cambia un catálogo desde otro proceso, para probar dos pedidos a la vez.
//
// Lo inicia UnitInUseConcurrencyTest.php con la acción, el id (0 al crear) y los
// datos en JSON. Escribe el id de su conexión y, al terminar, el resultado: el
// estado, el código y los campos con error.

declare(strict_types=1);

use App\Catalogs\ProductService;
use App\Catalogs\UnitService;
use App\Http\ApiError;
use App\Tests\Support\TestDatabase;

require __DIR__ . '/../../../vendor/autoload.php';
require __DIR__ . '/../../../bootstrap.php';

[, $action, $id, $json] = $argv;
$input = json_decode($json, true);

$connection = TestDatabase::connect();
echo $connection->fetchOne('SELECT CONNECTION_ID() AS id')['id'], "\n";

try {
    match ($action) {
        'update_unit' => (new UnitService($connection))->update((int) $id, $input),
        'create_product' => (new ProductService($connection))->create($input),
        'update_product' => (new ProductService($connection))->update((int) $id, $input),
    };
    echo 'saved';
} catch (ApiError $error) {
    echo implode(' ', [$error->status(), $error->errorCode(), ...array_keys($error->fields())]);
}
