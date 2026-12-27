<?php

// Texto de un error para los comandos, sin datos de la configuración.

declare(strict_types=1);

namespace App\Console;

use PDOException;
use RuntimeException;
use Throwable;

final class CommandError
{
    /**
     * Solo muestra el mensaje de los errores propios, que se escriben sin datos
     * de la configuración. Los de la base pueden traer su nombre, el usuario y
     * el servidor: de esos va el código, que basta para buscar la causa.
     */
    public static function describe(Throwable $error): string
    {
        // PDOException también es una RuntimeException: por eso va primero.
        if ($error instanceof PDOException) {
            $number = $error->errorInfo[1] ?? 'desconocido';

            return "La base respondió con el error {$number} (SQLSTATE {$error->getCode()}).";
        }

        if ($error instanceof RuntimeException) {
            return $error->getMessage();
        }

        return sprintf('Fallo inesperado: %s en %s:%d.', $error::class, basename($error->getFile()), $error->getLine());
    }
}
