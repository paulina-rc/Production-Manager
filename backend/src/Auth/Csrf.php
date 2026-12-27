<?php

// Token CSRF: lo emite y revisa que lo traigan los pedidos que cambian datos.

declare(strict_types=1);

namespace App\Auth;

use App\Http\ApiError;
use App\Http\Request;

/**
 * Demuestra que un pedido sale de las páginas del sistema y no de otro sitio.
 * Las reglas están en docs/api/sesion.md.
 */
final class Csrf
{
    private const HEADER = 'X-CSRF-Token';
    private const METHODS = ['POST', 'PATCH'];

    /**
     * Rutas que no exigen token, como "MÉTODO ruta". Solo iniciar sesión: quien
     * ingresa todavía no tiene uno. Vale aunque ya haya una sesión abierta en
     * ese navegador, para que ingresar de nuevo no dé un 403.
     *
     * No agregar otra sin documentarla en docs/api/convenciones.md.
     */
    private const EXEMPT_ROUTES = ['POST /api/session'];

    private const TOKEN_BYTES = 32;

    /**
     * Emite un token nuevo y lo guarda en la sesión; el anterior deja de
     * servir. Se llama después de cada Session::logIn(): al iniciar sesión y al
     * cambiar la contraseña. El vigente se lee con Session::csrfToken().
     */
    public static function issue(Session $session): string
    {
        $token = bin2hex(random_bytes(self::TOKEN_BYTES));
        $session->setCsrfToken($token);

        return $token;
    }

    /**
     * Sin sesión vigente no revisa nada: ese pedido lo rechaza con 401 quien
     * controla el acceso.
     *
     * @throws ApiError 403 csrf_invalid si el token falta o no coincide.
     */
    public static function verify(Request $request, Session $session): void
    {
        if (!self::applies($request) || !$session->isActive()) {
            return;
        }

        $expected = $session->csrfToken();
        $received = $request->header(self::HEADER);

        // hash_equals tarda lo mismo acierte o no: con ===, el tiempo de
        // respuesta daría pistas del token.
        if ($expected === null || $received === null || !hash_equals($expected, $received)) {
            throw ApiError::custom(
                403,
                'csrf_invalid',
                'No se pudo verificar el pedido. Recargue la página e intente de nuevo.',
            );
        }
    }

    private static function applies(Request $request): bool
    {
        $route = $request->method() . ' ' . self::withoutTrailingSlash($request->path());

        return in_array($request->method(), self::METHODS, true)
            && !in_array($route, self::EXEMPT_ROUTES, true);
    }

    /**
     * La misma regla de Router::withoutTrailingSlash(), que es privada: quita
     * una sola barra final. Si cambia allá, debe cambiar aquí; si no, una ruta
     * podría estar exenta con una forma de escribirla y no con la otra.
     */
    private static function withoutTrailingSlash(string $path): string
    {
        return $path !== '/' && str_ends_with($path, '/') ? substr($path, 0, -1) : $path;
    }
}
