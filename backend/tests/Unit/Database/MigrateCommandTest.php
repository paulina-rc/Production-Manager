<?php

// Comprueba lo que el comando de migraciones rechaza antes de usar la base.

declare(strict_types=1);

namespace App\Tests\Unit\Database;

use App\Database\MigrateCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MigrateCommandTest extends TestCase
{
    private const MISSING_CONFIG = __DIR__ . '/config-does-not-exist.php';

    private string $output = '';
    private string $errorOutput = '';

    #[DataProvider('webSapis')]
    public function testWebIsRejectedBeforeReadingConfig(string $sapi): void
    {
        self::assertSame(1, $this->runFrom($sapi));
        self::assertSame('', $this->output);
        // Si hubiera leído la configuración, el error sería que falta el archivo.
        self::assertSame(
            "Error: Este comando solo se puede usar desde la línea de comandos.\n",
            $this->errorOutput,
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function webSapis(): array
    {
        return [
            'Apache' => ['apache2handler'],
            'FastCGI' => ['fpm-fcgi'],
            'CGI' => ['cgi-fcgi'],
            'development server' => ['cli-server'],
        ];
    }

    public function testMissingConfigIsReported(): void
    {
        self::assertSame(1, $this->runFrom('cli'));
        self::assertSame('', $this->output);
        self::assertStringContainsString('No se encontró', $this->errorOutput);
        self::assertStringContainsString('config.example.php', $this->errorOutput);
    }

    private function runFrom(string $sapi): int
    {
        $command = new MigrateCommand(
            self::MISSING_CONFIG,
            __DIR__,
            fn (string $text) => $this->output .= $text,
            fn (string $text) => $this->errorOutput .= $text,
        );

        return $command->run($sapi);
    }
}
