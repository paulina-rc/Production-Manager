<?php

// Cuenta como la ve quien administra las cuentas.

declare(strict_types=1);

namespace App\Users;

use App\Auth\Role;
use DateTimeImmutable;

/**
 * Tiene solo los campos que docs/api/cuentas.md permite responder. Sin el hash
 * ni session_version, ninguna ruta puede devolverlos por error.
 */
final readonly class UserAccount
{
    /**
     * Todas las horas van en UTC.
     *
     * @param DateTimeImmutable|null $temporaryPasswordExpiresAt null si no tiene
     *     una contraseña temporal.
     * @param DateTimeImmutable|null $lastLoginAt null si nunca ha entrado.
     */
    public function __construct(
        public int $id,
        public string $fullName,
        public string $email,
        public Role $role,
        public bool $isActive,
        public bool $mustChangePassword,
        public ?DateTimeImmutable $temporaryPasswordExpiresAt,
        public ?DateTimeImmutable $lastLoginAt,
        public DateTimeImmutable $createdAt,
    ) {
    }
}
