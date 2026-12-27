<?php

// Conexión con la base de pruebas, para las pruebas de integración.
//
// Necesita una base MySQL o MariaDB vacía, solo para pruebas. Se indica con las
// variables de entorno TEST_DB_NAME, TEST_DB_HOST, TEST_DB_PORT, TEST_DB_USER y
// TEST_DB_PASSWORD. Sin TEST_DB_NAME, las pruebas que la usan se saltan.

declare(strict_types=1);

namespace App\Tests\Support;

use App\Config;
use App\Database\Connection;
use PHPUnit\Framework\Assert;

final class TestDatabase
{
    /**
     * Se llama desde setUpBeforeClass(): si falta la base, salta todas las
     * pruebas de la clase.
     */
    public static function connect(): Connection
    {
        $name = (string) getenv('TEST_DB_NAME');

        if ($name === '') {
            Assert::markTestSkipped('Falta TEST_DB_NAME: no hay una base de pruebas.');
        }

        // Las pruebas borran tablas, entre ellas schema_migrations. En una base
        // de trabajo se perderían datos y correrían de nuevo las migraciones.
        if (!str_ends_with($name, '_test')) {
            Assert::fail('El nombre de la base de pruebas debe terminar en "_test".');
        }

        return self::open($name);
    }

    /**
     * Config solo se carga desde un archivo, así que se escribe uno temporal.
     */
    private static function open(string $name): Connection
    {
        $values = [
            'db' => [
                'host' => getenv('TEST_DB_HOST') ?: '127.0.0.1',
                'port' => (int) (getenv('TEST_DB_PORT') ?: 3306),
                'name' => $name,
                'user' => getenv('TEST_DB_USER') ?: 'root',
                'password' => (string) getenv('TEST_DB_PASSWORD'),
                'charset' => 'utf8mb4',
            ],
            'debug' => false,
        ];
        $path = tempnam(sys_get_temp_dir(), 'config-test-');

        try {
            file_put_contents($path, '<?php return ' . var_export($values, true) . ';');

            return Connection::fromConfig(Config::load($path));
        } finally {
            unlink($path);
        }
    }
}
