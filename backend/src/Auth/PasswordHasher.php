<?php

// Hash de las contraseñas: lo calcula y comprueba si una contraseña coincide.

declare(strict_types=1);

namespace App\Auth;

/**
 * No recorta ni cambia la contraseña. El máximo de 72 bytes de bcrypt lo revisa
 * PasswordRules antes de llegar aquí.
 */
final class PasswordHasher
{
    /**
     * Cuánto trabajo cuesta cada hash: subirlo en 1 duplica el tiempo. Con 12 se
     * nota poco al ingresar, pero hace muy lento probar contraseñas si alguien
     * se lleva la base.
     *
     * Al cambiarlo hay que generar otro DUMMY_HASH con el mismo costo.
     */
    private const COST = 12;

    /**
     * Hash de un texto al azar que no se guardó: ninguna contraseña conocida
     * coincide. Es fijo para no gastar tiempo en calcular uno en cada pedido.
     */
    private const DUMMY_HASH = '$2y$12$MTk8ipt3g6QHpkCVFn3un.5yqWxkkuyKUzM.PAycoN5zQzPa26QbC';

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => self::COST]);
    }

    public static function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    /**
     * Dice si el hash se hizo con otro algoritmo u otro costo. Solo se puede
     * actualizar al ingresar, que es cuando se conoce la contraseña.
     */
    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => self::COST]);
    }

    /**
     * Se llama cuando el correo no tiene cuenta. Tarda lo mismo que verify():
     * si se respondiera de inmediato, el tiempo diría qué correos existen.
     */
    public static function verifyDummy(string $password): void
    {
        password_verify($password, self::DUMMY_HASH);
    }
}
