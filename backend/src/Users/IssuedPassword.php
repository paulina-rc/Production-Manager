<?php

// Contraseña temporal recién generada, junto con su cuenta.

declare(strict_types=1);

namespace App\Users;

/**
 * Es el único lugar donde la contraseña va en claro. Solo existe durante el
 * pedido que la genera: no se guarda ni se anota en el registro del servidor.
 *
 * Cuándo vence está en $user->temporaryPasswordExpiresAt.
 */
final readonly class IssuedPassword
{
    public function __construct(
        public UserAccount $user,
        public string $temporaryPassword,
    ) {
    }
}
