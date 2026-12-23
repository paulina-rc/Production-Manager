<?php

// Pedido que recibe la API: método, ruta, filtros, encabezados y cuerpo.

declare(strict_types=1);

namespace App\Http;

use stdClass;

/**
 * Pedido ya leído, que no cambia después.
 *
 * El resto de la API lo usa en vez de leer $_SERVER o $_GET, para que las
 * pruebas puedan armar un pedido cualquiera sin un servidor.
 */
final class Request
{
    /**
     * @param array<mixed> $query
     * @param array<string, string> $headers Con los nombres en minúsculas.
     */
    private function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $query,
        private readonly string $body,
        private readonly array $headers,
    ) {
    }

    /**
     * @param array<mixed> $query
     * @param array<string, string> $headers
     */
    public static function create(
        string $method,
        string $path,
        array $query = [],
        string $body = '',
        array $headers = [],
    ): self {
        return new self(
            strtoupper($method),
            // Se corta en el primer ? y no con parse_url, que falla con rutas
            // como //api y obligaría a tratar ese caso aparte.
            explode('?', $path, 2)[0],
            $query,
            $body,
            // HTTP no distingue mayúsculas en los nombres de los encabezados.
            array_change_key_case($headers, CASE_LOWER),
        );
    }

    public static function fromGlobals(): self
    {
        return self::create(
            $_SERVER['REQUEST_METHOD'] ?? 'GET',
            $_SERVER['REQUEST_URI'] ?? '/',
            $_GET,
            (string) file_get_contents('php://input'),
            self::headersFromServer($_SERVER),
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    /**
     * Devuelve null también si no es texto: ?page[]=1 llega como array, y quien
     * lee el filtro no tiene por qué esperarlo.
     */
    public function query(string $key): ?string
    {
        $value = $this->query[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * Devuelve los campos del cuerpo, o [] si no trae cuerpo: una acción puede
     * no necesitar datos.
     *
     * @return array<string, mixed>
     * @throws ApiError Si el cuerpo no es un objeto JSON. El mensaje no copia
     *     el error de PHP, que está en inglés y no ayuda a quien usa la pantalla.
     */
    public function json(): array
    {
        if ($this->body === '') {
            return [];
        }

        if (!$this->hasJsonContentType()) {
            throw ApiError::badRequest('El pedido debe enviarse como application/json.');
        }

        // Se lee primero como objeto porque, como array, {} y [] son iguales.
        $value = json_decode($this->body);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw ApiError::badRequest('El JSON del pedido está mal formado.');
        }

        if (!$value instanceof stdClass) {
            throw ApiError::badRequest('El cuerpo del pedido debe ser un objeto JSON.');
        }

        return json_decode($this->body, true);
    }

    private function hasJsonContentType(): bool
    {
        // Lo que sigue al ; es un parámetro, como charset=utf-8.
        $type = explode(';', $this->header('Content-Type') ?? '', 2)[0];

        return strtolower(trim($type)) === 'application/json';
    }

    /**
     * PHP entrega los encabezados como HTTP_NOMBRE_CON_GUIONES, menos
     * Content-Type, que llega sin el prefijo.
     *
     * @param array<string, mixed> $server
     * @return array<string, string>
     */
    private static function headersFromServer(array $server): array
    {
        $headers = [];

        foreach ($server as $key => $value) {
            if (is_string($value) && str_starts_with((string) $key, 'HTTP_')) {
                $headers[str_replace('_', '-', substr($key, strlen('HTTP_')))] = $value;
            }
        }

        if (isset($server['CONTENT_TYPE'])) {
            $headers['CONTENT-TYPE'] = $server['CONTENT_TYPE'];
        }

        return $headers;
    }
}
