<?php

// Comprueba qué dice cada error de configuración y que ninguno muestre los
// valores del archivo, sobre todo la contraseña de la base.

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Los errores terminan en el registro del servidor, que puede leer más gente
 * que config.php.
 */
final class ConfigErrorsTest extends TestCase
{
    /**
     * Valores que no aparecen en ningún otro texto: si uno sale en un error, es
     * porque se filtró del archivo.
     */
    private const DATABASE = [
        'host' => 'secret-host',
        'port' => 45678,
        'name' => 'secret-name',
        'user' => 'secret-user',
        'password' => 'secret-password',
        'charset' => 'secret-charset',
    ];

    public function testMissingFile(): void
    {
        $path = sys_get_temp_dir() . '/config-test-does-not-exist.php';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("No se encontró o no se puede leer el archivo de configuración: {$path}.");

        Config::load($path);
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('invalidValues')]
    public function testInvalidValuesNameKeyWithoutShowingValues(array $values, string $problems): void
    {
        $error = self::loadError('<?php return ' . var_export($values, true) . ';');

        self::assertSame("La configuración no es válida: {$problems}.", $error->getMessage());
        self::assertShowsNoValues($error);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidValues(): array
    {
        $database = self::DATABASE;

        return [
            'missing db' => [['debug' => false], 'falta "db" o no es un array'],
            'db is not an array' => [
                ['db' => 'secret-password', 'debug' => false],
                'falta "db" o no es un array',
            ],
            'missing db key' => [
                ['db' => array_diff_key($database, ['user' => true]), 'debug' => false],
                'falta "db.user"',
            ],
            'missing password' => [
                ['db' => array_diff_key($database, ['password' => true]), 'debug' => false],
                'falta "db.password"',
            ],
            'missing debug' => [['db' => $database], 'falta "debug"'],
            'port as text' => [
                ['db' => ['port' => '45678'] + $database, 'debug' => false],
                '"db.port" debe ser de tipo int',
            ],
            'password as array' => [
                ['db' => ['password' => ['secret-password']] + $database, 'debug' => false],
                '"db.password" debe ser de tipo string',
            ],
            'debug as text' => [
                ['db' => $database, 'debug' => 'secret-password'],
                '"debug" debe ser de tipo bool',
            ],
            'several problems' => [
                ['db' => ['host' => '', 'port' => '45678'] + $database],
                '"db.port" debe ser de tipo int; "db.host" está vacía; falta "debug"',
            ],
        ];
    }

    /**
     * El error original de PHP sí puede citar el texto del archivo.
     */
    #[DataProvider('brokenFiles')]
    public function testBrokenFileShowsNoValues(string $code, string $message): void
    {
        $error = self::loadError($code);

        self::assertSame($message, $error->getMessage());
        self::assertShowsNoValues($error);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function brokenFiles(): array
    {
        $phpError = 'El archivo de configuración tiene un error de PHP en la línea 2.';

        return [
            // Falta la coma: PHP cita 'secret-password' en su mensaje.
            'syntax error next to password' => [
                "<?php\nreturn ['user' => 'secret-user' 'secret-password'];",
                $phpError,
            ],
            // Sin comillas, PHP la busca como una constante y la nombra.
            'password without quotes' => [
                "<?php\nreturn ['password' => SECRET_PASSWORD];",
                $phpError,
            ],
            'exception with password' => [
                "<?php\nthrow new Exception('secret-password');",
                $phpError,
            ],
            'does not return an array' => [
                "<?php\nreturn 'secret-password';",
                'El archivo de configuración debe devolver un array.',
            ],
        ];
    }

    #[DataProvider('filesWithOutput')]
    public function testFileOutputIsDiscarded(string $code, string $message): void
    {
        $level = ob_get_level();
        ob_start();

        try {
            $error = self::loadError($code);
            $levelAfter = ob_get_level();
        } finally {
            $output = ob_get_clean();
        }

        self::assertSame('', $output);
        self::assertSame($level + 1, $levelAfter);
        self::assertSame($message, $error->getMessage());
        self::assertShowsNoValues($error);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function filesWithOutput(): array
    {
        $outputError = 'El archivo de configuración no debe imprimir nada. Revise que empiece con "<?php", '
            . 'sin espacios ni líneas antes.';
        $phpError = 'El archivo de configuración tiene un error de PHP en la línea 2.';

        // Ningún código empieza con el valor secreto: la traza muestra los
        // primeros 15 caracteres de lo que esta prueba le pasa a loadError().
        return [
            // Sin la etiqueta, PHP escribe el archivo en vez de ejecutarlo.
            'missing php tag' => ["return ['db' => ['password' => 'secret-password']];\n", $outputError],
            'blank line before php tag' => ["\n<?php\nreturn ['db' => 'secret-password'];", $outputError],
            'opens its own buffer' => ["<?php\nob_start(); echo 'secret-password'; return [];", $outputError],
            'output before failing' => [
                "<?php\necho 'secret-password'; throw new Exception('secret-password');",
                $phpError,
            ],
        ];
    }

    private static function assertShowsNoValues(RuntimeException $error): void
    {
        // Convertido a texto incluye la traza y los errores encadenados, que es
        // lo que un registro escribiría.
        $text = (string) $error;

        self::assertNull($error->getPrevious());
        self::assertStringNotContainsStringIgnoringCase('secret', $text);
        self::assertStringNotContainsString('45678', $text);
    }

    /**
     * Config solo se carga desde un archivo, así que se escribe uno temporal.
     */
    private static function loadError(string $code): RuntimeException
    {
        $path = tempnam(sys_get_temp_dir(), 'config-test-');

        try {
            file_put_contents($path, $code);
            Config::load($path);
        } catch (RuntimeException $error) {
            return $error;
        } finally {
            unlink($path);
        }

        self::fail('Se esperaba un error de configuración.');
    }
}
