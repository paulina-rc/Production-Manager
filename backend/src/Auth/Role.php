<?php

// Roles de una cuenta. Lo que puede hacer cada uno está en docs/permisos.md.

declare(strict_types=1);

namespace App\Auth;

/**
 * Los valores son los de users.role. Es un enum para que un rol mal escrito en
 * una ruta falle al arrancar y no deje a nadie sin permiso en silencio.
 */
enum Role: string
{
    case Admin = 'admin';
    case Professor = 'professor';
    case Administration = 'administration';
}
