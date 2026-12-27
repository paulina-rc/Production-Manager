<?php

// Cuenta con los datos que revisan la guardia y el ingreso.

declare(strict_types=1);

namespace App\Auth;

use DateTimeImmutable;

/**
 * No sale de App\Auth: lleva el hash de la contraseña. Las rutas reciben solo
 * $user.
 */
final readonly class Account
{
    /**
     * @param DateTimeImmutable|null $temporaryPasswordExpiresAt En UTC; null si
     *     no tiene una contraseña temporal.
     */
    public function __construct(
        public User $user,
        public string $passwordHash,
        public bool $isActive,
        public int $sessionVersion,
        public ?DateTimeImmutable $temporaryPasswordExpiresAt,
    ) {
    }

    /**
     * Pide también el cambio pendiente: una fecha vieja no debe cerrarle el paso
     * a quien ya cambió la contraseña.
     *
     * @param int $now Hora actual en segundos.
     */
    public function hasExpiredTemporaryPassword(int $now): bool
    {
        return $this->user->mustChangePassword
            && $this->temporaryPasswordExpiresAt !== null
            && $this->temporaryPasswordExpiresAt->getTimestamp() <= $now;
    }
}
