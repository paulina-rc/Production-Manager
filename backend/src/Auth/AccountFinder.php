<?php

// Búsqueda de cuentas, de solo lectura.

declare(strict_types=1);

namespace App\Auth;

/**
 * Es una interfaz para poder probar la guardia sin una base de datos. La API usa
 * DatabaseAccountFinder.
 *
 * Devuelve también las cuentas inactivas: quien la usa decide qué hacer.
 */
interface AccountFinder
{
    public function findById(int $id): ?Account;

    public function findByEmail(string $email): ?Account;
}
