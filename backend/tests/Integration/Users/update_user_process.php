<?php

// Edita una cuenta desde otro proceso, para probar dos cambios a la vez.
//
// Lo inicia LastActiveAdminConcurrencyTest.php con el id de la cuenta y los
// cambios en JSON. Escribe el id de su conexión y, al terminar, el resultado.

declare(strict_types=1);

use App\Http\ApiError;
use App\Tests\Support\TestDatabase;
use App\Users\UserService;

require __DIR__ . '/../../../vendor/autoload.php';
require __DIR__ . '/../../../bootstrap.php';

$connection = TestDatabase::connect();
echo $connection->fetchOne('SELECT CONNECTION_ID() AS id')['id'], "\n";

try {
    (new UserService($connection))->update((int) $argv[1], json_decode($argv[2], true));
    echo 'saved';
} catch (ApiError $error) {
    echo $error->status(), ' ', $error->errorCode();
}
