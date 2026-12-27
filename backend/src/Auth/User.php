<?php

// Persona que hace el pedido, como la reciben las rutas.

declare(strict_types=1);

namespace App\Auth;

/**
 * Solo lectura, y sin el hash de la contraseña: así ninguna ruta puede
 * devolverlo por error. Los datos que solo usa el ingreso están en Account.
 */
final readonly class User
{
    public function __construct(
        public int $id,
        public string $fullName,
        public string $email,
        public Role $role,
        public bool $mustChangePassword,
    ) {
    }
}
