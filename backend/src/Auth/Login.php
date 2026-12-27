<?php

// Ingreso: comprueba el correo y la contraseña, y abre la sesión.

declare(strict_types=1);

namespace App\Auth;

use App\Http\ApiError;
use Closure;

/**
 * El orden de las revisiones está en docs/api/sesion.md.
 */
final class Login
{
    private const EMAIL_LENGTH = 150;

    /** @var Closure(): int */
    private readonly Closure $clock;

    /**
     * @param (Closure(): int)|null $clock Hora actual en segundos. Se puede
     *     cambiar para que las pruebas no tengan que esperar.
     */
    public function __construct(
        private readonly AccountRepository $accounts,
        private readonly RateLimiter $limiter,
        private readonly Session $session,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? time(...);
    }

    /**
     * Si todo está bien, la sesión queda abierta y con su token CSRF.
     *
     * @param array<string, mixed> $input Cuerpo del pedido.
     * @throws ApiError 422 si faltan datos; 429 si hubo demasiados fallos; 401
     *     si no puede ingresar.
     */
    public function attempt(array $input, string $ip): User
    {
        [$email, $password] = self::validated($input);

        $this->limiter->check($email, $ip);
        $account = $this->accounts->findByEmail($email);

        if (!self::canLogIn($account, $password)) {
            $this->limiter->recordFailure($email, $ip);

            // Un solo error para todos los casos: no dice qué correos tienen
            // cuenta ni cuáles están inactivas.
            throw ApiError::custom(
                401,
                'invalid_credentials',
                'El correo o la contraseña no son correctos.',
            );
        }

        $now = ($this->clock)();

        // Va después de la contraseña, para que solo lo vea quien la conoce. No
        // cuenta como fallo, porque la contraseña era la correcta.
        if ($account->hasExpiredTemporaryPassword($now)) {
            throw ApiError::custom(
                401,
                'temporary_password_expired',
                'Su contraseña temporal venció. Pida una nueva a un administrador.',
            );
        }

        // Primero la base: si falla, no queda una sesión abierta a medias.
        $this->accounts->recordLogin(
            $account->user->id,
            $now,
            PasswordHasher::needsRehash($account->passwordHash) ? PasswordHasher::hash($password) : null,
        );
        $this->session->logIn($account->user->id, $account->sessionVersion);
        Csrf::issue($this->session);

        return $account->user;
    }

    /**
     * Comprueba siempre una contraseña, también si no hay cuenta o está
     * inactiva: así la respuesta tarda lo mismo en todos los casos.
     *
     * @phpstan-assert-if-true Account $account
     */
    private static function canLogIn(?Account $account, string $password): bool
    {
        if ($account === null) {
            PasswordHasher::verifyDummy($password);

            return false;
        }

        return PasswordHasher::verify($password, $account->passwordHash) && $account->isActive;
    }

    /**
     * La contraseña no se recorta ni se revisa con PasswordRules: aquí solo
     * importa si es la correcta.
     *
     * @param array<string, mixed> $input
     * @return array{string, string} El correo, sin espacios alrededor, y la
     *     contraseña.
     */
    private static function validated(array $input): array
    {
        $email = is_string($input['email'] ?? null) ? trim($input['email']) : '';
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';
        $fields = [];

        if ($email === '') {
            $fields['email'] = 'Escriba su correo.';
        } elseif (mb_strlen($email, 'UTF-8') > self::EMAIL_LENGTH) {
            $fields['email'] = 'El correo es muy largo. Use hasta 150 caracteres.';
        }

        if ($password === '') {
            $fields['password'] = 'Escriba su contraseña.';
        }

        if ($fields !== []) {
            throw ApiError::validationFailed($fields);
        }

        return [$email, $password];
    }
}
