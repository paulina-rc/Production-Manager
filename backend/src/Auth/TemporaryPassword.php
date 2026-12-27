<?php

// Contraseña temporal: la genera y calcula cuándo vence.

declare(strict_types=1);

namespace App\Auth;

use DateTimeImmutable;

/**
 * Las reglas están en docs/decisiones/0004-contrasena-temporal.md.
 */
final class TemporaryPassword
{
    private const LENGTH = 16;

    /**
     * Sin 0, O, 1, l ni I, que se confunden al copiarla de un papel.
     */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';

    /**
     * 72 horas: alcanza para entregarla con un fin de semana de por medio, y una
     * olvidada en un mensaje deja de servir pronto.
     */
    private const LIFETIME_SECONDS = 72 * 60 * 60;

    public static function generate(): string
    {
        // Una al azar puede salir sin números. Se genera otra completa, en vez
        // de cambiarle un carácter, para que todas las válidas sean igual de
        // probables.
        do {
            $password = self::random();
        } while (PasswordRules::check($password) !== null);

        return $password;
    }

    /**
     * @param int $now Hora actual en segundos.
     * @return DateTimeImmutable En UTC.
     */
    public static function expiresAt(int $now): DateTimeImmutable
    {
        // Con @, PHP siempre usa UTC.
        return new DateTimeImmutable('@' . ($now + self::LIFETIME_SECONDS));
    }

    private static function random(): string
    {
        $password = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            // random_int no se puede predecir; rand y mt_rand, sí.
            $password .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $password;
    }
}
