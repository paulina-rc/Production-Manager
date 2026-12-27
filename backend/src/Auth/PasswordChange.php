<?php

// Cambio de la contraseña propia.

declare(strict_types=1);

namespace App\Auth;

use App\Http\ApiError;
use Closure;

/**
 * Las reglas están en docs/api/sesion.md.
 */
final class PasswordChange
{
    /** @var Closure(): int */
    private readonly Closure $clock;

    /**
     * @param (Closure(): int)|null $clock Hora actual en segundos. Se puede
     *     cambiar para que las pruebas no tengan que esperar.
     */
    public function __construct(
        private readonly AccountRepository $accounts,
        private readonly Session $session,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? time(...);
    }

    /**
     * Cierra las demás sesiones de la persona. Esta sigue abierta, con un id y
     * un token CSRF nuevos.
     *
     * @param array<string, mixed> $input Cuerpo del pedido.
     * @return User La persona, ya sin el cambio pendiente.
     * @throws ApiError 422 si algún dato no sirve; 401 si la contraseña se cambió
     *     desde otra sesión durante este pedido.
     */
    public function change(User $user, array $input): User
    {
        [$current, $new] = self::validated($input);
        $account = $this->accounts->findById($user->id);

        if ($account === null) {
            throw $this->sessionEnded();
        }

        self::checkPasswords($current, $new, $account->passwordHash);

        // Primero la base: si falla, la sesión queda como estaba y sigue
        // sirviendo con la contraseña anterior.
        $changed = $this->accounts->changePassword(
            $user->id,
            $account->sessionVersion,
            PasswordHasher::hash($new),
            ($this->clock)(),
        );

        if (!$changed) {
            throw $this->sessionEnded();
        }

        $this->session->logIn($user->id, $account->sessionVersion + 1);
        Csrf::issue($this->session);

        return new User($user->id, $user->fullName, $user->email, $user->role, false);
    }

    /**
     * La contraseña cambió después de que la guardia revisó la sesión, así que
     * esta ya no vale: se responde lo mismo que en el pedido siguiente.
     */
    private function sessionEnded(): ApiError
    {
        $this->session->logOut();

        return ApiError::unauthenticated();
    }

    private static function checkPasswords(string $current, string $new, string $hash): void
    {
        if (!PasswordHasher::verify($current, $hash)) {
            throw ApiError::validationFailed(['current_password' => 'La contraseña actual no es correcta.']);
        }

        // La comparación va al final porque calcular el hash es lo más lento.
        $error = PasswordRules::check($new)
            ?? (PasswordHasher::verify($new, $hash) ? 'La contraseña nueva debe ser distinta de la actual.' : null);

        if ($error !== null) {
            throw ApiError::validationFailed(['new_password' => $error]);
        }
    }

    /**
     * No recorta ninguna: los espacios cuentan.
     *
     * @param array<string, mixed> $input
     * @return array{string, string} La contraseña actual y la nueva.
     */
    private static function validated(array $input): array
    {
        $current = is_string($input['current_password'] ?? null) ? $input['current_password'] : '';
        $new = is_string($input['new_password'] ?? null) ? $input['new_password'] : '';
        $fields = [];

        if ($current === '') {
            $fields['current_password'] = 'Escriba su contraseña actual.';
        }

        if ($new === '') {
            $fields['new_password'] = 'Escriba la contraseña nueva.';
        }

        if ($fields !== []) {
            throw ApiError::validationFailed($fields);
        }

        return [$current, $new];
    }
}
