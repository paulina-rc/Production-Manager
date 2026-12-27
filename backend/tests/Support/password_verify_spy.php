<?php

// Reemplaza password_verify dentro de App\Auth para saber con qué hash se llamó.
//
// PHP busca una función primero en el espacio de nombres de quien la llama, así
// que PasswordHasher usa esta. Se carga con require y solo en una prueba con su
// propio proceso: una vez definida, no se puede quitar.

declare(strict_types=1);

namespace App\Auth;

function password_verify(string $password, string $hash): bool
{
    verifiedHashes($hash);

    return \password_verify($password, $hash);
}

/**
 * @param string|null $new Uno para agregar; null para solo leerlos.
 * @return list<string> Los hashes que se revisaron, en orden.
 */
function verifiedHashes(?string $new = null): array
{
    static $hashes = [];

    if ($new !== null) {
        $hashes[] = $new;
    }

    return $hashes;
}
