<?php

// Acceso a las cuentas que necesitan la guardia y el ingreso.

declare(strict_types=1);

namespace App\Auth;

/**
 * Es una interfaz para poder probar la guardia sin una base de datos. La API usa
 * DatabaseAccountRepository.
 *
 * Devuelve también las cuentas inactivas: quien la usa decide qué hacer.
 */
interface AccountRepository
{
    public function findById(int $id): ?Account;

    public function findByEmail(string $email): ?Account;

    /**
     * Anota el ingreso en last_login_at. No toca updated_at, porque la cuenta no
     * se modificó.
     *
     * @param int $now Hora actual en segundos.
     * @param string|null $newHash El hash con el costo actual, si el guardado era
     *     de otro; null para dejarlo igual.
     */
    public function recordLogin(int $id, int $now, ?string $newHash): void;

    /**
     * Guarda una contraseña elegida por la persona: deja de ser temporal y sube
     * session_version, lo que cierra todas sus sesiones.
     *
     * @param int $sessionVersion La que tenía la cuenta al comprobar la
     *     contraseña actual.
     * @param int $now Hora actual en segundos.
     * @return bool false si session_version ya no es esa, porque la contraseña
     *     se cambió mientras tanto. En ese caso no guarda nada.
     */
    public function changePassword(int $id, int $sessionVersion, string $newHash, int $now): bool;
}
