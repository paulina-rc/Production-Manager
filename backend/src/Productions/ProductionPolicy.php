<?php

// Dice quién puede editar una producción.

declare(strict_types=1);

namespace App\Productions;

use App\Auth\Role;
use App\Auth\User;

/**
 * Los permisos están en docs/permisos.md. La usan ProductionService, que es quien
 * protege, y can_edit en las respuestas: así no se pueden contradecir.
 */
final class ProductionPolicy
{
    /**
     * @param int $registeredBy Quien la registró. Quien la procesó no cuenta.
     */
    public static function canEdit(User $user, int $registeredBy): bool
    {
        // Sin default: un rol nuevo falla hasta que se decida qué puede hacer.
        return match ($user->role) {
            Role::Admin, Role::Administration => true,
            Role::Professor => $user->id === $registeredBy,
        };
    }
}
