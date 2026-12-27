<?php

// Navegador de mentira: hace pedidos a las rutas reales sin un servidor.

declare(strict_types=1);

namespace App\Tests\Support;

use App\Auth\DatabaseAccountRepository;
use App\Auth\Guard;
use App\Auth\Session;
use App\Database\Connection;
use App\Http\ApiError;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use PHPUnit\Framework\Assert;

/**
 * Arma cada pedido igual que public/index.php y recuerda la cookie de sesión.
 * Dos clientes con el mismo almacenamiento son dos navegadores.
 *
 * Usa sesiones reales de PHP: la prueba debe ir en su propio proceso. El
 * encabezado Set-Cookie no se ve aquí, porque PHP no lo guarda en la terminal.
 */
final class ApiClient
{
    public const IP = '192.0.2.1';

    private const COOKIE = 'pm_session';

    /** Lo que lleva la cookie; null si el navegador no tiene una. */
    public ?string $sessionId = null;

    public function __construct(
        private readonly Connection $database,
        private readonly MemorySessionStorage $storage,
    ) {
    }

    /**
     * @param array<string, mixed>|null $body Con null, el pedido no lleva cuerpo.
     * @param string|null $token El token CSRF; con null, no se envía.
     */
    public function request(string $method, string $path, ?array $body = null, ?string $token = null): Response
    {
        $headers = $token === null ? [] : ['X-CSRF-Token' => $token];

        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
        }

        $json = $body === null ? '' : json_encode((object) $body, JSON_THROW_ON_ERROR);

        return $this->send(Request::create($method, $path, [], $json, $headers, self::IP));
    }

    public function send(Request $request): Response
    {
        $_COOKIE = $this->sessionId === null ? [] : [self::COOKIE => $this->sessionId];
        $_SESSION = [];
        // En un mismo proceso, PHP recuerda el id del pedido anterior y no
        // vuelve a leer la cookie.
        session_id($this->sessionId ?? '');

        try {
            $response = $this->router()->dispatch($request);
        } catch (ApiError $error) {
            $response = Response::error($error);
        }

        // Sin una sesión abierta al final, la cookie no existía o se borró.
        $this->sessionId = session_status() === PHP_SESSION_ACTIVE ? (string) session_id() : null;
        session_write_close();

        return $response;
    }

    /**
     * @return string El token CSRF.
     */
    public function logIn(string $email = AuthTables::EMAIL, string $password = AuthTables::PASSWORD): string
    {
        $response = $this->request('POST', '/api/session', ['email' => $email, 'password' => $password]);
        Assert::assertSame(200, $response->status(), $response->body());

        return self::json($response)['data']['csrf_token'];
    }

    /**
     * @return array<string, mixed>
     */
    public static function json(Response $response): array
    {
        return json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function router(): Router
    {
        $config = TestDatabase::config();
        $session = new Session($config->session(), null, $this->storage);
        $guard = new Guard($session, new DatabaseAccountRepository($this->database));
        $router = new Router($guard->authorize(...));

        $registerRoutes = require __DIR__ . '/../../routes.php';
        $registerRoutes($router, $this->database, $config, $session);

        return $router;
    }
}
