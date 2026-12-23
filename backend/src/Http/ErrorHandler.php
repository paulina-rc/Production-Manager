<?php

// Convierte cualquier error en una respuesta y registra los inesperados.

declare(strict_types=1);

namespace App\Http;

use Closure;
use Throwable;

/**
 * Único lugar que decide qué ve el cliente cuando algo falla.
 */
final class ErrorHandler
{
    /** @var Closure(string): mixed */
    private readonly Closure $log;

    /**
     * Recibe el registro, en vez de llamar a error_log, para que las pruebas
     * revisen qué se anota sin escribir en el servidor.
     *
     * @param callable(string): mixed $log
     */
    public function __construct(callable $log)
    {
        $this->log = $log(...);
    }

    public function respond(Throwable $error): Response
    {
        // Es una respuesta prevista, como un 404. Registrarla escondería entre
        // ruido los errores que sí hay que revisar.
        if ($error instanceof ApiError) {
            return Response::error($error);
        }

        ($this->log)(self::describe($error));

        return Response::error(ApiError::internal());
    }

    /**
     * Este texto puede traer datos personales, como el correo de un valor
     * repetido (ver docs/privacidad.md). Por eso se queda en el registro del
     * servidor y nunca va en la respuesta.
     */
    private static function describe(Throwable $error): string
    {
        return sprintf(
            "%s: %s en %s:%d\n%s",
            $error::class,
            $error->getMessage(),
            $error->getFile(),
            $error->getLine(),
            $error->getTraceAsString(),
        );
    }
}
