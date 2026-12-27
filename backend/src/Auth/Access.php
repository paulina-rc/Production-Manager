<?php

// Acceso que exige una ruta: pública, con sesión o solo para ciertos roles.

declare(strict_types=1);

namespace App\Auth;

/**
 * Se declara al registrar la ruta, en routes.php. Una ruta que no lo declara
 * exige sesión: olvidarlo nunca la deja abierta.
 */
final readonly class Access
{
    /**
     * @param list<Role>|null $roles Los que pueden entrar; null si cualquiera.
     */
    private function __construct(
        public bool $isPublic,
        public bool $allowsPendingPassword,
        private ?array $roles = null,
    ) {
    }

    /**
     * No pide sesión. Por eso tampoco la frena una contraseña temporal
     * pendiente: ingresar de nuevo debe ser posible.
     */
    public static function public(): self
    {
        return new self(isPublic: true, allowsPendingPassword: true);
    }

    /**
     * Cualquier persona con sesión, sin importar su rol.
     */
    public static function authenticated(): self
    {
        return new self(isPublic: false, allowsPendingPassword: false);
    }

    /**
     * Pide al menos uno: una lista vacía no dejaría entrar a nadie.
     */
    public static function roles(Role $role, Role ...$others): self
    {
        return new self(false, false, [$role, ...array_values($others)]);
    }

    /**
     * La misma regla, pero también vale mientras falta cambiar la contraseña
     * temporal. Solo para las rutas que docs/api/sesion.md indica.
     */
    public function withPendingPassword(): self
    {
        return new self($this->isPublic, true, $this->roles);
    }

    public function allowsRole(Role $role): bool
    {
        return $this->roles === null || in_array($role, $this->roles, true);
    }
}
