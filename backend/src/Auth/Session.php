<?php

// Sesión de quien ingresó: la abre, la vence por inactividad y la cierra.

declare(strict_types=1);

namespace App\Auth;

use Closure;
use RuntimeException;
use SessionHandlerInterface;

/**
 * Envuelve las sesiones nativas de PHP. Las reglas están en docs/api/sesion.md.
 *
 * Solo sabe quién ingresó y cuándo fue su último pedido. Si la cuenta sigue
 * activa, o si session_version todavía coincide, lo revisa quien la use, porque
 * para eso hay que leer la base.
 */
final class Session
{
    private readonly string $cookieName;
    private readonly bool $cookieSecure;
    private readonly int $idleSeconds;

    /** @var Closure(): int */
    private readonly Closure $clock;

    /**
     * El reloj y el almacenamiento se pueden cambiar para que las pruebas
     * adelanten la hora y guarden en memoria. La API no los indica.
     *
     * @param array{cookie_name?: string, cookie_secure?: bool, idle_minutes?: int} $settings
     *     Lo que devuelve Config::session(); lo que falte toma el valor por
     *     defecto.
     * @param (Closure(): int)|null $clock Hora actual en segundos.
     * @param SessionHandlerInterface|null $handler Dónde se guardan los datos;
     *     con null, donde diga la configuración de PHP.
     * @throws RuntimeException Si el nombre o los minutos no sirven.
     */
    public function __construct(
        array $settings = [],
        ?Closure $clock = null,
        private readonly ?SessionHandlerInterface $handler = null,
    ) {
        $idleMinutes = $settings['idle_minutes'] ?? 30;
        $this->cookieName = $settings['cookie_name'] ?? 'pm_session';
        // Si nadie lo indica, va encendida: olvidar la clave no debe dejar la
        // cookie sin protección.
        $this->cookieSecure = $settings['cookie_secure'] ?? true;
        $this->clock = $clock ?? time(...);

        if ($idleMinutes < 1) {
            throw new RuntimeException('"session.idle_minutes" debe ser 1 o más.');
        }

        // PHP no acepta un nombre solo con números ni con ciertos símbolos.
        if (preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/D', $this->cookieName) !== 1) {
            throw new RuntimeException(
                '"session.cookie_name" debe empezar con una letra y llevar solo letras, números, "-" o "_".',
            );
        }

        $this->idleSeconds = $idleMinutes * 60;
    }

    /**
     * Recupera la sesión del pedido, si trae una, y renueva su plazo. Si venció
     * o no es de nadie, la destruye.
     *
     * Sin cookie no abre nada: así, quien no ha ingresado no recibe una cookie
     * ni ocupa espacio en el servidor.
     */
    public function start(): void
    {
        if (!isset($_COOKIE[$this->cookieName])) {
            return;
        }

        $this->open();

        if (!$this->isActive() || $this->isExpired()) {
            $this->logOut();

            return;
        }

        $_SESSION['last_seen_at'] = ($this->clock)();
    }

    /**
     * Abre una sesión autenticada con un id nuevo. El anterior deja de servir,
     * para que nadie use uno que conocía desde antes.
     *
     * También sirve al cambiar la contraseña, con la session_version nueva.
     */
    public function logIn(int $userId, int $sessionVersion): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            $this->open();
        }

        if (!session_regenerate_id(true)) {
            throw new RuntimeException('No se pudo renovar el id de la sesión.');
        }

        // Se reemplaza todo: no debe quedar nada de quien usó antes este
        // navegador.
        $_SESSION = [
            'user_id' => $userId,
            'session_version' => $sessionVersion,
            'last_seen_at' => ($this->clock)(),
        ];
    }

    /**
     * Borra los datos, destruye la sesión y le pide al navegador que borre la
     * cookie. No hace nada si no hay una sesión abierta.
     */
    public function logOut(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        // session_destroy borra lo guardado, pero no esta variable.
        $_SESSION = [];
        session_destroy();

        setcookie($this->cookieName, '', [
            'expires' => 1,
            'path' => '/',
            'secure' => $this->cookieSecure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public function isActive(): bool
    {
        return session_status() === PHP_SESSION_ACTIVE
            && isset($_SESSION['user_id'], $_SESSION['session_version'], $_SESSION['last_seen_at']);
    }

    public function userId(): ?int
    {
        return $this->isActive() ? $_SESSION['user_id'] : null;
    }

    public function sessionVersion(): ?int
    {
        return $this->isActive() ? $_SESSION['session_version'] : null;
    }

    /**
     * Después de logIn() no hay token hasta que Csrf emite uno: el anterior se
     * borra con los demás datos.
     */
    public function csrfToken(): ?string
    {
        return $this->isActive() ? $_SESSION['csrf_token'] ?? null : null;
    }

    /**
     * @throws RuntimeException Si no hay una sesión vigente donde guardarlo.
     */
    public function setCsrfToken(string $token): void
    {
        if (!$this->isActive()) {
            throw new RuntimeException('No hay una sesión vigente para guardar el token CSRF.');
        }

        $_SESSION['csrf_token'] = $token;
    }

    private function isExpired(): bool
    {
        return ($this->clock)() - $_SESSION['last_seen_at'] > $this->idleSeconds;
    }

    private function open(): void
    {
        if ($this->handler !== null) {
            session_set_save_handler($this->handler);
        }

        // Todo se fija aquí para no depender del php.ini de cada servidor.
        $started = session_start([
            'name' => $this->cookieName,
            'use_cookies' => true,
            // El id nunca se acepta ni se escribe en la dirección.
            'use_only_cookies' => true,
            'use_trans_sid' => false,
            // Un id que el servidor no creó se cambia por uno nuevo.
            'use_strict_mode' => true,
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => $this->cookieSecure,
            'cookie_path' => '/',
            'cookie_domain' => '',
            // Dura hasta cerrar el navegador; el vencimiento por inactividad lo
            // controla el servidor.
            'cookie_lifetime' => 0,
            // PHP puede borrar los datos después de este tiempo: si fuera menor
            // que la inactividad, la sesión se perdería antes.
            'gc_maxlifetime' => max($this->idleSeconds, (int) ini_get('session.gc_maxlifetime')),
        ]);

        if (!$started) {
            throw new RuntimeException('No se pudo abrir la sesión.');
        }
    }
}
