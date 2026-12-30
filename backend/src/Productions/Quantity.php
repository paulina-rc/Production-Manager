<?php

// Revisa la cantidad de una producción y la deja con dos decimales.

declare(strict_types=1);

namespace App\Productions;

/**
 * Las reglas y los mensajes están en docs/api/producciones.md.
 *
 * Trabaja con texto y no con float, que redondea: la cantidad debe guardarse
 * exactamente como se escribió.
 */
final class Quantity
{
    /** Lo más que cabe en productions.quantity, DECIMAL(10,2): 99999999.99. */
    private const MAX_WHOLE = '99999999';
    private const MAX_DECIMALS = '99';

    private const DECIMAL_PLACES = 2;

    /**
     * No revisa si la unidad acepta decimales: eso lo hace el servicio.
     *
     * @return string|null El primer mensaje que corresponde, o null si sirve.
     */
    public static function check(mixed $value): ?string
    {
        $text = self::toText($value);

        if ($text === '') {
            return 'Escriba la cantidad.';
        }

        // Sin la D, $ aceptaría un salto de línea al final.
        if ($text === null || preg_match('/^-?\d+(\.\d+)?$/D', $text) !== 1) {
            return 'Escriba un número, con punto para los decimales.';
        }

        [$whole, $decimals] = self::split($text);

        return match (true) {
            !self::isPositive($text) => 'La cantidad debe ser mayor que cero.',
            self::isTooLarge($whole, $decimals) => 'La cantidad es muy grande. Use hasta 99999999.99.',
            strlen($decimals) > self::DECIMAL_PLACES => 'Use hasta 2 decimales.',
            default => null,
        };
    }

    /**
     * Devuelve la cantidad como la guarda la base: 12 y "012" son "12.00".
     *
     * @param int|float|string $value Un valor que ya pasó check().
     */
    public static function normalize(int|float|string $value): string
    {
        [$whole, $decimals] = self::split((string) self::toText($value));

        return ($whole === '' ? '0' : $whole) . '.' . str_pad($decimals, self::DECIMAL_PLACES, '0');
    }

    /**
     * @param string $quantity Un valor que ya pasó por normalize().
     */
    public static function hasDecimals(string $quantity): bool
    {
        return !str_ends_with($quantity, '.00');
    }

    /**
     * @return string|null Vacío si falta, o null si no es ni texto ni número.
     */
    private static function toText(mixed $value): ?string
    {
        return match (true) {
            $value === null => '',
            is_string($value) => trim($value),
            is_int($value) => (string) $value,
            is_float($value) => self::floatToText($value),
            default => null,
        };
    }

    /**
     * Escribe un float con todas sus cifras y sin exponente.
     */
    private static function floatToText(float $value): string
    {
        // Un número del JSON que no cabe en un float, como 1e999, llega como
        // infinito. Se trata como el más grande que cabe.
        if (is_infinite($value)) {
            $value = $value > 0 ? PHP_FLOAT_MAX : -PHP_FLOAT_MAX;
        }

        // (string) redondea a 14 cifras: 12.000000000000002 quedaría en 12. Con
        // -1 salen las necesarias para que sea el mismo número.
        $text = sprintf('%.*h', -1, $value);

        if (!str_contains($text, 'e')) {
            return $text;
        }

        [$number, $exponent] = explode('e', $text);
        $sign = str_starts_with($number, '-') ? '-' : '';
        $digits = str_replace(['-', '.'], '', $number);
        $places = (int) $exponent;

        return $sign . ($places < 0
            ? '0.' . str_repeat('0', -$places - 1) . $digits
            : str_pad($digits, $places + 1, '0'));
    }

    /**
     * Separa la parte entera, sin ceros a la izquierda, de los decimales.
     *
     * @return array{string, string}
     */
    private static function split(string $text): array
    {
        $parts = explode('.', $text);

        return [ltrim($parts[0], '0'), $parts[1] ?? ''];
    }

    private static function isPositive(string $text): bool
    {
        return !str_starts_with($text, '-') && strpbrk($text, '123456789') !== false;
    }

    private static function isTooLarge(string $whole, string $decimals): bool
    {
        if (strlen($whole) !== strlen(self::MAX_WHOLE)) {
            return strlen($whole) > strlen(self::MAX_WHOLE);
        }

        // Sin ceros al final, 99999999.990 es igual al máximo y no mayor.
        return $whole === self::MAX_WHOLE && strcmp(rtrim($decimals, '0'), self::MAX_DECIMALS) > 0;
    }
}
