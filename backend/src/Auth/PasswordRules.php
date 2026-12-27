<?php

// Reglas que debe cumplir una contraseña nueva.

declare(strict_types=1);

namespace App\Auth;

/**
 * Solo valida: no calcula el hash ni compara contraseñas.
 *
 * No recorta espacios. La persona debe poder ingresar con lo mismo que
 * escribió, y quitarle algo sin avisar se lo impediría.
 */
final class PasswordRules
{
    private const MIN_CHARACTERS = 10;

    /**
     * bcrypt ignora lo que pasa de 72 bytes: sin este límite, dos contraseñas
     * largas que empiezan igual servirían para la misma cuenta.
     */
    private const MAX_BYTES = 72;

    /**
     * Devuelve solo el primer incumplimiento, porque en fields va un mensaje
     * por campo.
     *
     * @return string|null El mensaje para fields, o null si es válida.
     */
    public static function check(string $password): ?string
    {
        return match (true) {
            // bcrypt corta la contraseña en el carácter nulo, en silencio: solo
            // contaría lo que va antes. El teclado no lo escribe, pero un
            // pedido directo a la API puede traerlo.
            str_contains($password, "\0")
                => 'La contraseña contiene caracteres no permitidos.',
            // En caracteres, que es lo que cuenta la persona: en bytes, una ñ
            // valdría por dos.
            mb_strlen($password, 'UTF-8') < self::MIN_CHARACTERS
                => 'La contraseña debe tener al menos 10 caracteres.',
            // En bytes, porque así mide bcrypt.
            strlen($password) > self::MAX_BYTES
                => 'La contraseña es muy larga. Use hasta 72 caracteres; las tildes y la ñ cuentan por dos.',
            // \p{L} es una letra de cualquier alfabeto: con a-z, una á o una ñ
            // no contarían.
            preg_match('/\p{L}/u', $password) !== 1
                => 'La contraseña debe tener al menos una letra.',
            // \p{Nd} es un dígito.
            preg_match('/\p{Nd}/u', $password) !== 1
                => 'La contraseña debe tener al menos un número.',
            default => null,
        };
    }
}
