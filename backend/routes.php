<?php

// Lista de rutas de la API: conecta cada ruta con el código que la atiende.

declare(strict_types=1);

use App\Auth\Access;
use App\Auth\Csrf;
use App\Auth\DatabaseAccountRepository;
use App\Auth\Login;
use App\Auth\RateLimiter;
use App\Auth\Session;
use App\Auth\User;
use App\Config;
use App\Database\Connection;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;

return static function (Router $router, Connection $database, Config $config, Session $session): void {
    // Cada módulo registra aquí sus rutas y el acceso que exige cada una. Sin
    // Access, una ruta exige sesión; la que es pública lo dice.

    // Le dice al monitoreo que la API está viva: solo confirma que el servidor
    // recibe y responde pedidos. Sin cookie de sesión no consulta la base.
    $router->get('/api/health', static fn (): Response => Response::noContent(), Access::public());

    // Sesión: docs/api/sesion.md.
    $login = new Login(
        new DatabaseAccountRepository($database),
        new RateLimiter($database, $config->loginLimits()),
        $session,
    );
    $sessionResponse = static fn (User $user): Response => Response::data([
        'user' => [
            'id' => $user->id,
            'full_name' => $user->fullName,
            'email' => $user->email,
            'role' => $user->role->value,
            'must_change_password' => $user->mustChangePassword,
        ],
        // La sesión siempre debería tener uno. Si faltara, sin este la página no
        // podría guardar nada hasta que la persona ingrese de nuevo.
        'csrf_token' => $session->csrfToken() ?? Csrf::issue($session),
    ]);

    $router->post(
        '/api/session',
        static fn (Request $request): Response => $sessionResponse($login->attempt($request->json(), $request->ip())),
        Access::public(),
    );
    $router->get(
        '/api/session',
        static fn (Request $request, array $params, User $user): Response => $sessionResponse($user),
        Access::authenticated()->withPendingPassword(),
    );
    $router->post('/api/session/logout', static function () use ($session): Response {
        $session->logOut();

        return Response::noContent();
    }, Access::authenticated()->withPendingPassword());
};
