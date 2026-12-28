<?php

// Guardia: decide si un pedido puede llegar a su ruta y quién lo hace.

declare(strict_types=1);

namespace App\Auth;

use App\Http\ApiError;
use App\Http\Request;
use Closure;

/**
 * El enrutador la llama antes de ejecutar cada ruta. El orden de las revisiones
 * está en docs/api/sesion.md.
 */
final class Guard
{
    /** @var Closure(): int */
    private readonly Closure $clock;

    /**
     * @param (Closure(): int)|null $clock Hora actual en segundos. Se puede
     *     cambiar para que las pruebas no tengan que esperar.
     */
    public function __construct(
        private readonly Session $session,
        private readonly AccountRepository $accounts,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? time(...);
    }

    /**
     * @return User|null Quién hace el pedido. Solo puede ser null en una ruta
     *     pública.
     * @throws ApiError 401 sin una sesión válida o si venció la contraseña
     *     temporal; 403 si el token CSRF no sirve, falta cambiar la contraseña
     *     temporal o el rol no alcanza.
     */
    public function authorize(Request $request, Access $access): ?User
    {
        $this->session->start();
        $user = $this->currentUser($access);

        if ($user === null && !$access->isPublic) {
            throw ApiError::unauthenticated();
        }

        // Va después de la sesión: si ya no sirve, la persona debe ingresar de
        // nuevo, y un 403 le pediría recargar la página sin resolver nada.
        Csrf::verify($request, $this->session);

        if ($user === null) {
            return null;
        }

        if ($user->mustChangePassword && !$access->allowsPendingPassword) {
            throw ApiError::custom(
                403,
                'password_change_required',
                'Debe cambiar su contraseña temporal para continuar.',
            );
        }

        if (!$access->allowsRole($user->role)) {
            throw ApiError::forbidden();
        }

        return $user;
    }

    /**
     * Lee la cuenta de la base en cada pedido, para que desactivarla o cambiarle
     * el rol valga de inmediato. Si la sesión ya no sirve, la cierra.
     *
     * @throws ApiError 401 si venció la contraseña temporal, salvo en una ruta
     *     pública, donde la persona sigue como anónima.
     */
    private function currentUser(Access $access): ?User
    {
        $userId = $this->session->userId();

        if ($userId === null) {
            return null;
        }

        $account = $this->accounts->findById($userId);

        // session_version sube al cambiar la contraseña, al generar una temporal,
        // al desactivar la cuenta y al recuperar el acceso: así se cierran las
        // sesiones que estaban abiertas, aunque la cuenta ya esté activa de nuevo.
        if (
            $account === null
            || !$account->isActive
            || $account->sessionVersion !== $this->session->sessionVersion()
        ) {
            $this->session->logOut();

            return null;
        }

        if ($account->hasExpiredTemporaryPassword(($this->clock)())) {
            $this->session->logOut();

            // Lleva su propio código para que la persona sepa que debe pedir
            // otra: ingresar de nuevo con la misma no le serviría.
            return $access->isPublic ? null : throw ApiError::custom(
                401,
                'temporary_password_expired',
                'Su contraseña temporal venció. Pida una nueva a un administrador.',
            );
        }

        return $account->user;
    }
}
