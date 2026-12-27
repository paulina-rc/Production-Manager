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
        return Connection::fromConfig(self::config());
    }

    /**
     * La configuración que leería la API, con la base de pruebas.
     */
    public static function config(): Config
    {
        return self::load(self::settings());
    }

    /**
     * Lo que devolvería config.php. Salta la prueba si falta la base.
     *
     * @return array<string, mixed>
     */
    public static function settings(): array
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

        return [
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
    }

    /**
     * Para probar lo que debe pasar antes de usar la base: cualquier consulta
     * falla, porque en el puerto 1 no hay un servidor. No necesita una base.
     */
    public static function unavailable(): Connection
    {
        return Connection::fromConfig(self::load([
            'db' => [
                'host' => '127.0.0.1',
                'port' => 1,
                'name' => 'unavailable_test',
                'user' => 'nobody',
                'password' => '',
                'charset' => 'utf8mb4',
            ],
            'debug' => false,
        ]));
    }

    /**
     * Config solo se carga desde un archivo, así que se escribe uno temporal.
     *
     * @param array<string, mixed> $settings
     */
    private static function load(array $settings): Config
    {
        $path = tempnam(sys_get_temp_dir(), 'config-test-');

        try {
            file_put_contents($path, '<?php return ' . var_export($settings, true) . ';');

            return Config::load($path);
        } finally {
            unlink($path);
        }
    }
}
