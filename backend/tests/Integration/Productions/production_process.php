<?php

// Registra una producción o edita una unidad desde otro proceso, para probar dos
// pedidos a la vez.
//
// Lo inicia ProductionConcurrencyTest.php con la acción, un id (el de quien
// registra o el de la unidad), la hora en segundos y los datos en JSON. Escribe
// el id de su conexión y, al terminar, el resultado: el estado, el código y los
// campos con error.

declare(strict_types=1);

use App\Auth\Role;
use App\Auth\User;
use App\Catalogs\UnitService;
use App\Http\ApiError;
use App\Productions\ProductionService;
use App\Tests\Support\AuthTables;
use App\Tests\Support\TestDatabase;

require __DIR__ . '/../../../vendor/autoload.php';
require __DIR__ . '/../../../bootstrap.php';

[, $action, $id, $now, $json] = $argv;
$input = json_decode($json, true);
$clock = static fn (): int => (int) $now;

$connection = TestDatabase::connect();
echo $connection->fetchOne('SELECT CONNECTION_ID() AS id')['id'], "\n";

try {
    match ($action) {
        'create_production' => (new ProductionService($connection, $clock))->create(
            $input,
            new User((int) $id, 'Ana Mora', AuthTables::EMAIL, Role::Professor, false),
        ),
        'update_unit' => (new UnitService($connection, $clock))->update((int) $id, $input),
    };
    echo 'saved';
} catch (ApiError $error) {
    echo implode(' ', [$error->status(), $error->errorCode(), ...array_keys($error->fields())]);
}
