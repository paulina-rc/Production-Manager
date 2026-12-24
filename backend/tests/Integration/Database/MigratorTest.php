<?php

// Comprueba que las migraciones se aplican en orden, una sola vez, y qué queda si una falla.
//
// Necesita una base MySQL o MariaDB vacía, solo para pruebas. Se indica con las
// variables de entorno TEST_DB_NAME, TEST_DB_HOST, TEST_DB_PORT, TEST_DB_USER y
// TEST_DB_PASSWORD. Sin TEST_DB_NAME, estas pruebas se saltan.

declare(strict_types=1);

namespace App\Tests\Integration\Database;

use App\Config;
use App\Database\Connection;
use App\Database\Migrator;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MigratorTest extends TestCase
{
    private const CREATE_ONE = 'CREATE TABLE test_one (id INT PRIMARY KEY)';
    private const CREATE_TWO = 'CREATE TABLE test_two (id INT PRIMARY KEY)';

    // Falla si test_one no existe: así se nota si el orden cambia.
    private const ALTER_ONE = 'ALTER TABLE test_one ADD name VARCHAR(50)';

    private static Connection $connection;

    private string $directory;

    public static function setUpBeforeClass(): void
    {
        $name = (string) getenv('TEST_DB_NAME');

        if ($name === '') {
            self::markTestSkipped('Falta TEST_DB_NAME: no hay una base de pruebas.');
        }

        // Estas pruebas borran schema_migrations. En una base de trabajo, eso
        // haría correr de nuevo todas las migraciones.
        if (!str_ends_with($name, '_test')) {
            self::fail('El nombre de la base de pruebas debe terminar en "_test".');
        }

        self::$connection = self::connect($name);
    }

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/migrator-test-' . bin2hex(random_bytes(8));
        mkdir($this->directory);

        // También antes: una corrida interrumpida no llega a tearDown.
        self::dropTables();
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*.sql'));
        rmdir($this->directory);

        self::dropTables();
    }

    public function testRunAppliesMigrationsInOrder(): void
    {
        // Se crean al revés para que el orden no dependa de cuál se escribió antes.
        $this->addMigration('0002_alter_one.sql', self::ALTER_ONE);
        $this->addMigration('0001_create_one.sql', self::CREATE_ONE);

        $applied = $this->migrator()->run($this->directory);

        self::assertSame(['0001_create_one.sql', '0002_alter_one.sql'], $applied);
        self::assertSame($applied, self::loggedFiles());
        self::assertTrue(self::tableExists('test_one'));
    }

    public function testSecondRunAppliesNothing(): void
    {
        $this->addMigration('0001_create_one.sql', self::CREATE_ONE);
        $this->migrator()->run($this->directory);

        self::assertSame([], $this->migrator()->run($this->directory));
        self::assertSame(['0001_create_one.sql'], self::loggedFiles());
    }

    public function testRunAppliesOnlyNewMigrations(): void
    {
        $this->addMigration('0001_create_one.sql', self::CREATE_ONE);
        $this->migrator()->run($this->directory);
        $this->addMigration('0002_create_two.sql', self::CREATE_TWO);

        self::assertSame(['0002_create_two.sql'], $this->migrator()->run($this->directory));
        self::assertTrue(self::tableExists('test_two'));
    }

    public function testRunRejectsMissingDirectoryWithoutTouchingDatabase(): void
    {
        try {
            $this->migrator()->run($this->directory . '/missing');
            self::fail('Debía rechazar la carpeta.');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('/missing', $error->getMessage());
        }

        self::assertFalse(self::tableExists('schema_migrations'));
    }

    public function testPendingListsMigrationsWithoutChangingDatabase(): void
    {
        $this->addMigration('0002_create_two.sql', self::CREATE_TWO);
        $this->addMigration('0001_create_one.sql', self::CREATE_ONE);

        self::assertSame(
            ['0001_create_one.sql', '0002_create_two.sql'],
            $this->migrator()->pending($this->directory),
        );
        self::assertFalse(self::tableExists('schema_migrations'));
        self::assertFalse(self::tableExists('test_one'));
    }

    public function testPendingIsEmptyAfterRun(): void
    {
        $this->addMigration('0001_create_one.sql', self::CREATE_ONE);
        $this->migrator()->run($this->directory);

        self::assertSame([], $this->migrator()->pending($this->directory));
    }

    #[DataProvider('invalidSql')]
    public function testFailedMigrationStopsRunAndKeepsPreviousOnes(string $sql): void
    {
        $this->addMigration('0001_create_one.sql', self::CREATE_ONE);
        $this->addMigration('0002_invalid.sql', $sql);
        $this->addMigration('0003_alter_one.sql', self::ALTER_ONE);

        try {
            $this->migrator()->run($this->directory);
            self::fail('Debía fallar la segunda migración.');
        } catch (PDOException) {
            // Lo que importa es cómo queda la base, que se revisa abajo.
        }

        self::assertTrue(self::tableExists('test_one'));
        self::assertFalse(self::tableExists('test_two'));
        self::assertSame(['0001_create_one.sql'], self::loggedFiles());
        self::assertSame(
            ['0002_invalid.sql', '0003_alter_one.sql'],
            $this->migrator()->pending($this->directory),
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidSql(): array
    {
        return [
            'syntax error' => ['CREATE TABLA test_two (id INT)'],
            'two statements' => [self::CREATE_TWO . '; ' . self::ALTER_ONE],
        ];
    }

    private function migrator(): Migrator
    {
        return new Migrator(self::$connection);
    }

    private function addMigration(string $filename, string $sql): void
    {
        file_put_contents("{$this->directory}/{$filename}", $sql);
    }

    /**
     * @return list<string>
     */
    private static function loggedFiles(): array
    {
        $rows = self::$connection->fetchAll('SELECT filename FROM schema_migrations ORDER BY filename');

        return array_column($rows, 'filename');
    }

    private static function tableExists(string $table): bool
    {
        return self::$connection->fetchOne(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$table],
        ) !== null;
    }

    private static function dropTables(): void
    {
        self::$connection->execute('DROP TABLE IF EXISTS schema_migrations, test_one, test_two');
    }

    /**
     * Config solo se carga desde un archivo, así que se escribe uno temporal.
     */
    private static function connect(string $name): Connection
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
