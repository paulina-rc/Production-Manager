<?php

// Comprueba cómo se leen las secciones opcionales de la configuración.

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ConfigTest extends TestCase
{
    /**
     * @param array<string, mixed> $section
     * @param array<string, bool|int|string> $expected
     */
    #[DataProvider('validSections')]
    public function testSessionReturnsOnlyKnownKeysInFile(array $section, array $expected): void
    {
        self::assertSame($expected, self::load($section)->session());
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, bool|int|string>}>
     */
    public static function validSections(): array
    {
        $complete = ['cookie_name' => 'otra', 'cookie_secure' => false, 'idle_minutes' => 5];

        return [
            'missing' => [[], []],
            'empty' => [['session' => []], []],
            'complete' => [['session' => $complete], $complete],
            'partial' => [['session' => ['idle_minutes' => 5]], ['idle_minutes' => 5]],
            'unknown key' => [['session' => ['idle_minutes' => 5, 'other' => 1]], ['idle_minutes' => 5]],
        ];
    }

    /**
     * @param array<string, mixed> $section
     */
    #[DataProvider('invalidSections')]
    public function testSessionRejectsInvalidSection(array $section, string $problems): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("La configuración no es válida: {$problems}.");

        self::load($section);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidSections(): array
    {
        return [
            // Con conversión, el texto "false" contaría como verdadero.
            'wrong types' => [
                ['session' => ['cookie_name' => 1, 'cookie_secure' => 'false', 'idle_minutes' => '30']],
                '"session.cookie_name" debe ser de tipo string; '
                    . '"session.cookie_secure" debe ser de tipo bool; '
                    . '"session.idle_minutes" debe ser de tipo int',
            ],
            'null key' => [
                ['session' => ['cookie_secure' => null]],
                '"session.cookie_secure" debe ser de tipo bool',
            ],
            'null' => [['session' => null], '"session" debe ser un array'],
        ];
    }

    /**
     * @param array<string, mixed> $section
     * @param array<string, int> $expected
     */
    #[DataProvider('validLoginLimits')]
    public function testLoginLimitsReturnsOnlyKnownKeysInFile(array $section, array $expected): void
    {
        self::assertSame($expected, self::load($section)->loginLimits());
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, int>}>
     */
    public static function validLoginLimits(): array
    {
        $complete = ['window_minutes' => 1, 'pair_max_failures' => 2, 'ip_max_failures' => 3];

        return [
            'missing' => [[], []],
            'complete' => [['login_limits' => $complete], $complete],
            'partial' => [['login_limits' => ['ip_max_failures' => 60]], ['ip_max_failures' => 60]],
            'longest window' => [['login_limits' => ['window_minutes' => 1440]], ['window_minutes' => 1440]],
            'unknown key' => [['login_limits' => ['other' => 1]], []],
        ];
    }

    /**
     * @param array<string, mixed> $section
     */
    #[DataProvider('invalidLoginLimits')]
    public function testLoginLimitsRejectsInvalidSection(array $section, string $problems): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("La configuración no es válida: {$problems}.");

        self::load($section);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidLoginLimits(): array
    {
        return [
            'wrong types' => [
                ['login_limits' => ['window_minutes' => '15', 'pair_max_failures' => 5.0, 'ip_max_failures' => null]],
                '"login_limits.window_minutes" debe ser de tipo int; '
                    . '"login_limits.pair_max_failures" debe ser de tipo int; '
                    . '"login_limits.ip_max_failures" debe ser de tipo int',
            ],
            'zero and negative' => [
                ['login_limits' => ['window_minutes' => 0, 'pair_max_failures' => -1]],
                '"login_limits.window_minutes" debe ser 1 o más; '
                    . '"login_limits.pair_max_failures" debe ser 1 o más',
            ],
            'window over 24 hours' => [
                ['login_limits' => ['window_minutes' => 1441]],
                '"login_limits.window_minutes" debe ser 1440 o menos (24 horas)',
            ],
            'null' => [['login_limits' => null], '"login_limits" debe ser un array'],
        ];
    }

    /**
     * Config solo se carga desde un archivo, así que se escribe uno temporal
     * con lo obligatorio y la sección que se prueba.
     *
     * @param array<string, mixed> $section
     */
    private static function load(array $section): Config
    {
        $values = $section + [
            'db' => [
                'host' => '127.0.0.1',
                'port' => 3306,
                'name' => 'example',
                'user' => 'example',
                'password' => '',
                'charset' => 'utf8mb4',
            ],
            'debug' => false,
        ];
        $path = tempnam(sys_get_temp_dir(), 'config-test-');

        try {
            file_put_contents($path, '<?php return ' . var_export($values, true) . ';');

            return Config::load($path);
        } finally {
            unlink($path);
        }
    }
}
