<?php

// Comprueba qué aplica backend/migrate.php, qué escribe y con qué código sale.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Database;

use App\Database\Connection;
use App\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Corre una copia del script en una carpeta temporal, con su propio config.php y
 * sus migraciones: nunca lee backend/config.php ni usa la base de trabajo.
 */
final class MigrateCommandTest extends TestCase
{
    private const BACKEND = __DIR__ . '/../../..';

    private static Connection $connection;

    private string $directory;

    public static function setUpBeforeClass(): void
    {
        self::$connection = TestDatabase::connect();
    }

    protected function setUp(): void
    {
        $backend = var_export((string) realpath(self::BACKEND), true);
        $this->directory = sys_get_temp_dir() . '/migrate-test-' . bin2hex(random_bytes(8));

        // Solo para este usuario: config.php lleva la clave de la base.
        mkdir($this->directory, 0700);
        mkdir("{$this->directory}/migrations");
        copy(self::BACKEND . '/migrate.php', "{$this->directory}/migrate.php");
        file_put_contents("{$this->directory}/bootstrap.php", "<?php require {$backend} . '/bootstrap.php';");
        $this->writeConfig(TestDatabase::settings());

        // También antes: una corrida interrumpida no llega a tearDown.
        self::dropAllTables();
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/migrations/*'));
        rmdir($this->directory . '/migrations');
        array_map(unlink(...), glob($this->directory . '/*'));
        rmdir($this->directory);

        self::dropAllTables();
    }

    public function testFirstRunAppliesAllAndSecondAppliesNone(): void
    {
        $files = array_map(basename(...), glob(self::BACKEND . '/migrations/*.sql'));
        self::assertNotSame([], $files);

        foreach ($files as $file) {
            copy(self::BACKEND . "/migrations/{$file}", "{$this->directory}/migrations/{$file}");
        }

        self::assertSame(
            [0, "Migraciones aplicadas:\n  " . implode("\n  ", $files) . "\n", ''],
            $this->migrate(),
        );
        self::assertContains('users', self::tables());
        self::assertContains('login_attempts', self::tables());
        $tables = self::tables();

        self::assertSame([0, "No hay migraciones pendientes.\n", ''], $this->migrate());
        self::assertSame($tables, self::tables());
    }

    public function testFailedMigrationIsReportedWithoutDatabaseDetails(): void
    {
        $this->addMigration('0001_create_one.sql', 'CREATE TABLE test_one (id INT PRIMARY KEY)');
        // El mensaje de la base para este error incluye el nombre de la base.
        $this->addMigration('0002_drop_missing.sql', 'DROP TABLE missing_table');
        $this->addMigration('0003_create_two.sql', 'CREATE TABLE test_two (id INT PRIMARY KEY)');

        [$code, $output, $errorOutput] = $this->migrate();

        self::assertSame(1, $code);
        self::assertSame("Migraciones aplicadas:\n  0001_create_one.sql\n", $output);
        self::assertSame(
            "Error: Se detuvo en 0002_drop_missing.sql. La base respondió con el error 1051 (SQLSTATE 42S02).\n",
            $errorOutput,
        );
        self::assertSame(['schema_migrations', 'test_one'], self::tables());
    }

    /**
     * @param array<string, string> $changes
     */
    #[DataProvider('unusableConnections')]
    public function testConnectionErrorDoesNotShowConfigValues(array $changes): void
    {
        $settings = TestDatabase::settings();
        $settings['db'] = [...$settings['db'], ...$changes];
        $this->writeConfig($settings);
        $this->addMigration('0001_create_one.sql', 'CREATE TABLE test_one (id INT PRIMARY KEY)');

        [$code, $output, $errorOutput] = $this->migrate();

        self::assertSame(1, $code);
        self::assertSame('', $output);
        self::assertMatchesRegularExpression(
            '/\AError: No se pudo conectar con la base de datos( \(código \w+\))?\.\n\z/',
            $errorOutput,
        );
        self::assertStringNotContainsString('secret', $errorOutput);
        self::assertSame([], self::tables());
    }

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function unusableConnections(): array
    {
        return [
            'wrong password' => [['user' => 'secret-user', 'password' => 'secret-password']],
            // PHP da además un aviso que cita el servidor. ".invalid" nunca existe.
            'unknown host' => [['host' => 'secret-host.invalid', 'password' => 'secret-password']],
        ];
    }

    /**
     * @return array{int, string, string} El código de salida, la salida y la
     *     salida de error.
     */
    private function migrate(): array
    {
        $process = proc_open(
            [PHP_BINARY, "{$this->directory}/migrate.php"],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        fclose($pipes[0]);
        // Son textos cortos: no llenan la tubería mientras se lee la otra.
        $output = (string) stream_get_contents($pipes[1]);
        $errorOutput = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $output, $errorOutput];
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function writeConfig(array $settings): void
    {
        file_put_contents(
            "{$this->directory}/config.php",
            '<?php return ' . var_export($settings, true) . ';',
        );
    }

    private function addMigration(string $filename, string $sql): void
    {
        file_put_contents("{$this->directory}/migrations/{$filename}", $sql);
    }

    /**
     * @return list<string>
     */
    private static function tables(): array
    {
        $rows = self::$connection->fetchAll(
            'SELECT table_name AS name FROM information_schema.tables
            WHERE table_schema = DATABASE() ORDER BY table_name',
        );

        return array_column($rows, 'name');
    }

    /**
     * Todas, y no una lista fija, para que siga sirviendo con cada migración
     * nueva. TestDatabase ya exigió que el nombre de la base termine en "_test".
     */
    private static function dropAllTables(): void
    {
        // Si no, una clave foránea impediría borrar en cualquier orden.
        self::$connection->execute('SET FOREIGN_KEY_CHECKS = 0');

        foreach (self::tables() as $table) {
            self::$connection->execute("DROP TABLE `{$table}`");
        }

        self::$connection->execute('SET FOREIGN_KEY_CHECKS = 1');
    }
}
