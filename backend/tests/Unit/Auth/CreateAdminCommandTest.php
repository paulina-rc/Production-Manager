<?php

// Comprueba lo que create-admin.php rechaza antes de usar la base.

declare(strict_types=1);

namespace App\Tests\Unit\Auth;

use App\Auth\CreateAdminCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Usa un config.php que no existe: cualquier otro error prueba que el comando se
 * detuvo antes de leerlo.
 */
final class CreateAdminCommandTest extends TestCase
{
    private const EMAIL = '--email=ana@example.com';
    private const NAME = '--name=Ana Mora';

    private string $output = '';
    private string $errorOutput = '';

    #[DataProvider('webSapis')]
    public function testWebIsRejected(string $sapi): void
    {
        self::assertSame(1, $this->runCommand([self::EMAIL, self::NAME], $sapi));
        self::assertSame(
            "Error: Este comando solo se puede usar desde la línea de comandos.\n",
            $this->errorOutput,
        );
        self::assertSame('', $this->output);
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

    /**
     * @param list<string> $arguments
     */
    #[DataProvider('invalidArguments')]
    public function testInvalidArgumentsAreRejected(array $arguments, string $message): void
    {
        self::assertSame(1, $this->runCommand($arguments));
        self::assertStringStartsWith("Error: {$message}", $this->errorOutput);
        self::assertSame('', $this->output);
    }

    /**
     * @return array<string, array{list<string>, string}>
     */
    public static function invalidArguments(): array
    {
        return [
            'nothing' => [[], 'Falta el correo.'],
            'missing email' => [[self::NAME], 'Falta el correo.'],
            'email without value' => [[self::NAME, '--email'], 'Falta el correo.'],
            'email with only spaces' => [['--email=  ', self::NAME], 'Falta el correo.'],
            'invalid email' => [['--email=ana', self::NAME], 'El correo no es válido.'],
            '151 character email' => [
                ['--email=' . str_repeat('a', 139) . '@example.com', self::NAME],
                'El correo es muy largo.',
            ],
            'missing name' => [[self::EMAIL], 'Falta el nombre.'],
            'name with only spaces' => [[self::EMAIL, '--name=  '], 'Falta el nombre.'],
            '101 character name' => [[self::EMAIL, '--name=' . str_repeat('ñ', 101)], 'El nombre es muy largo.'],
            'name in other encoding' => [[self::EMAIL, "--name=Mar\xEDa"], 'El nombre no se pudo leer.'],
            'invalid email when recovering' => [['--email=ana', '--recover'], 'El correo no es válido.'],
            'name when recovering' => [[self::EMAIL, self::NAME, '--recover'], '--name no se usa con --recover'],
        ];
    }

    /**
     * @param list<string> $extra
     */
    #[DataProvider('passwordArguments')]
    public function testPasswordIsNotAcceptedNorRepeated(array $extra): void
    {
        self::assertSame(1, $this->runCommand([self::EMAIL, self::NAME, ...$extra]));
        self::assertStringContainsString('La contraseña no se indica', $this->errorOutput);
        self::assertStringNotContainsString('ejemplo2026', $this->errorOutput);
    }

    /**
     * @return array<string, array{list<string>}>
     */
    public static function passwordArguments(): array
    {
        return [
            'with equals' => [['--password=ejemplo2026']],
            'separated' => [['--password', 'ejemplo2026']],
            'alone' => [['ejemplo2026']],
        ];
    }

    public function testMissingConfigIsReported(): void
    {
        // La forma separada también vale: llega hasta leer la configuración.
        self::assertSame(1, $this->runCommand(['--email', 'ana@example.com', '--name', 'Ana Mora']));
        self::assertStringContainsString('config.example.php', $this->errorOutput);
        self::assertSame('', $this->output);
    }

    /**
     * @param list<string> $arguments
     */
    private function runCommand(array $arguments, string $sapi = 'cli'): int
    {
        $command = new CreateAdminCommand(
            __DIR__ . '/config-does-not-exist.php',
            fn (string $text) => $this->output .= $text,
            fn (string $text) => $this->errorOutput .= $text,
        );

        return $command->run($sapi, $arguments);
    }
}
