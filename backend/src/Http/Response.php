<?php

// Respuesta de la API: estado, encabezados y cuerpo en JSON.

declare(strict_types=1);

namespace App\Http;

use JsonException;

/**
 * Respuesta con la forma descrita en docs/api/convenciones.md.
 *
 * Guarda todo antes de enviarlo para que las pruebas puedan revisarla sin un
 * servidor, y para que un fallo al armarla ocurra antes de enviar nada.
 */
final class Response
{
    private const JSON_HEADERS = [
        'Content-Type' => 'application/json; charset=utf-8',
        // Las respuestas llevan datos privados: ni el navegador ni un equipo
        // intermedio deben guardar una copia.
        'Cache-Control' => 'no-store',
    ];

    /**
     * Es privado para que toda respuesta salga con una de las formas del
     * contrato.
     *
     * @param array<string, string> $headers
     */
    private function __construct(
        private readonly int $status,
        private readonly array $headers,
        private readonly string $body,
    ) {
    }

    /**
     * @throws JsonException Si los datos no se pueden convertir a JSON.
     */
    public static function data(mixed $data, int $status = 200): self
    {
        return self::json($status, ['data' => $data]);
    }

    /**
     * @throws JsonException Si los datos no se pueden convertir a JSON.
     */
    public static function created(mixed $data): self
    {
        return self::data($data, 201);
    }

    /**
     * @param array<mixed> $items Los elementos de esta página.
     * @param int $total Los que cumplen los filtros, sumando todas las páginas.
     * @throws JsonException Si los datos no se pueden convertir a JSON.
     */
    public static function list(array $items, int $page, int $perPage, int $total): self
    {
        return self::json(200, [
            // Sin array_values, un array filtrado, con saltos en las claves,
            // saldría como objeto y no como lista.
            'data' => array_values($items),
            'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => $total],
        ]);
    }

    public static function noContent(): self
    {
        return new self(204, [], '');
    }

    /**
     * @throws JsonException Si el mensaje no se puede convertir a JSON.
     */
    public static function error(ApiError $error): self
    {
        return self::json($error->status(), $error->toBody(), $error->headers());
    }

    public function status(): int
    {
        return $this->status;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function send(): void
    {
        http_response_code($this->status);

        if ($this->body === '') {
            // PHP agrega un Content-Type por su cuenta si no se le quita el
            // valor por defecto, y aquí no hay contenido que describir.
            ini_set('default_mimetype', '');
        }

        foreach ($this->headers as $name => $value) {
            header("{$name}: {$value}");
        }

        echo $this->body;
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     */
    private static function json(int $status, array $body, array $headers = []): self
    {
        // Con JSON_THROW_ON_ERROR, un dato que no se puede convertir falla aquí
        // y no sale como una respuesta vacía con estado 200.
        $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return new self($status, [...$headers, ...self::JSON_HEADERS], $json);
    }
}
