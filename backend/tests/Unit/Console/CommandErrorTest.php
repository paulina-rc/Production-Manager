<?php

// Comprueba qué parte de cada error muestran los comandos.

declare(strict_types=1);

namespace App\Tests\Unit\Console;

use App\Console\CommandError;
use ErrorException;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CommandErrorTest extends TestCase
{
    public function testOwnErrorShowsMessage(): void
    {
        self::assertSame('Falta el correo.', CommandError::describe(new RuntimeException('Falta el correo.')));
    }

    public function testDatabaseErrorShowsOnlyCodes(): void
    {
        $error = new PDOException("Table 'secret.users' doesn't exist");
        $error->errorInfo = ['42S02', 1146, "Table 'secret.users' doesn't exist"];

        // PDO pone el SQLSTATE en code, que PHP no deja pasar como texto.
        self::assertSame(
            'La base respondió con el error 1146 (SQLSTATE 0).',
            CommandError::describe($error),
        );
    }

    public function testDatabaseErrorWithoutDetail(): void
    {
        self::assertSame(
            'La base respondió con el error desconocido (SQLSTATE 0).',
            CommandError::describe(new PDOException('secret')),
        );
    }

    public function testUnexpectedErrorShowsOnlyClassAndPlace(): void
    {
        $error = new ErrorException('getaddrinfo for secret failed', 0, E_WARNING, '/srv/app/Connection.php', 12);

        self::assertSame(
            'Fallo inesperado: ErrorException en Connection.php:12.',
            CommandError::describe($error),
        );
    }
}
