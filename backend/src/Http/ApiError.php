<?php

// Error que la API responde con un estado HTTP y un cuerpo con forma fija.

declare(strict_types=1);

namespace App\Http;

use RuntimeException;

/**
 * Error con la forma descrita en docs/api/convenciones.md.
 *
 * Es una excepción para que un servicio pueda detener el pedido desde
 * cualquier punto, sin pasar el error de función en función.
 *
 * Su mensaje se muestra en pantalla: va en español y sin detalles internos.
 */
final class ApiError extends RuntimeException
{
    /**
     * Es privado para que nadie arme un error con un estado y un código que
     * no combinan: cada método estático ya trae la pareja correcta.
     *
     * El código se llama errorCode porque Exception ya usa $code y getCode()
     * para un número.
     *
     * @param array<string, string> $fields
     * @param array<string, string> $headers
     */
    private function __construct(
        private readonly int $status,
        private readonly string $errorCode,
        string $message,
        private readonly array $fields = [],
        private readonly array $headers = [],
    ) {
        parent::__construct($message);
    }

    public static function badRequest(string $message = 'No se pudo leer el pedido.'): self
    {
        return new self(400, 'bad_request', $message);
    }

    public static function unauthenticated(string $message = 'Inicie sesión para continuar.'): self
    {
        return new self(401, 'unauthenticated', $message);
    }

    public static function forbidden(string $message = 'No tiene permiso para hacer esta acción.'): self
    {
        return new self(403, 'forbidden', $message);
    }

    public static function notFound(string $message = 'No se encontró lo que busca.'): self
    {
        return new self(404, 'not_found', $message);
    }

    /**
     * Pide los métodos aceptados porque un 405 debe decirlos en Allow.
     *
     * @param list<string> $allowedMethods
     */
    public static function methodNotAllowed(
        array $allowedMethods,
        string $message = 'Esta acción no está disponible.',
    ): self {
        return new self(405, 'method_not_allowed', $message, headers: ['Allow' => implode(', ', $allowedMethods)]);
    }

    /**
     * Solo para choques con el estado actual. Un valor repetido es un error
     * de validación.
     */
    public static function conflict(
        string $message = 'No se puede hacer este cambio en el estado actual.',
    ): self {
        return new self(409, 'conflict', $message);
    }

    /**
     * @param array<string, string> $fields Un mensaje por campo con error, con
     *     el nombre del campo como clave.
     */
    public static function validationFailed(
        array $fields,
        string $message = 'Revise los campos marcados.',
    ): self {
        return new self(422, 'validation_failed', $message, $fields);
    }

    /**
     * Pide los segundos de espera porque un 429 debe decirlos en Retry-After.
     */
    public static function tooManyRequests(
        int $retryAfterSeconds,
        string $message = 'Hubo demasiados intentos. Espere un momento e intente de nuevo.',
    ): self {
        return new self(429, 'too_many_requests', $message, headers: ['Retry-After' => (string) $retryAfterSeconds]);
    }

    /**
     * No recibe nada, ni siquiera un mensaje: así no hay forma de que el texto
     * del error original llegue al cliente. Ese detalle va al registro del
     * servidor.
     */
    public static function internal(): self
    {
        return new self(500, 'internal_error', 'Ocurrió un error en el servidor. Intente de nuevo.');
    }

    /**
     * Para los códigos propios de un módulo, como month_closed con 403. Usarlo
     * solo con códigos que el módulo describe en su archivo de docs/api/: las
     * páginas deciden con ellos y deben poder consultarlos.
     *
     * @param array<string, string> $fields Solo para errores de validación (422).
     */
    public static function custom(int $status, string $errorCode, string $message, array $fields = []): self
    {
        return new self($status, $errorCode, $message, $fields);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * @return array<string, string>
     */
    public function fields(): array
    {
        return $this->fields;
    }

    /**
     * Encabezados que la respuesta debe llevar además de los comunes.
     *
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    /**
     * @return array{error: array{code: string, message: string, fields?: array<string, string>}}
     */
    public function toBody(): array
    {
        $error = ['code' => $this->errorCode, 'message' => $this->getMessage()];

        // Se omite si está vacío: el contrato dice que solo aparece en errores
        // de validación, y además PHP lo escribiría como [] y no como {}.
        if ($this->fields !== []) {
            $error['fields'] = $this->fields;
        }

        return ['error' => $error];
    }
}
