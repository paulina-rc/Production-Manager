<?php

// Comprueba qué cantidades se aceptan, cómo quedan y qué mensaje lleva cada error.

declare(strict_types=1);

namespace App\Tests\Unit\Productions;

use App\Productions\Quantity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QuantityTest extends TestCase
{
    private const MISSING = 'Escriba la cantidad.';
    private const NOT_A_NUMBER = 'Escriba un número, con punto para los decimales.';
    private const NOT_POSITIVE = 'La cantidad debe ser mayor que cero.';
    private const TOO_LARGE = 'La cantidad es muy grande. Use hasta 99999999.99.';
    private const TOO_MANY_DECIMALS = 'Use hasta 2 decimales.';

    #[DataProvider('validQuantities')]
    public function testValidQuantities(int|float|string $value, string $expected): void
    {
        self::assertNull(Quantity::check($value));
        self::assertSame($expected, Quantity::normalize($value));
    }

    /**
     * @return array<string, array{int|float|string, string}>
     */
    public static function validQuantities(): array
    {
        return [
            'integer' => [12, '12.00'],
            'integer as text' => ['12', '12.00'],
            'float' => [12.5, '12.50'],
            'float without decimals' => [12.0, '12.00'],
            // Ninguno de los dos es exacto en un float.
            'inexact float' => [0.29, '0.29'],
            'large inexact float' => [99999999.99, '99999999.99'],
            'one decimal' => ['12.5', '12.50'],
            'two decimals' => ['12.50', '12.50'],
            'zeros before' => ['007.5', '7.50'],
            'smallest' => ['0.01', '0.01'],
            'smallest as float' => [0.01, '0.01'],
            'several zeros before the point' => ['000.5', '0.50'],
            'largest' => ['99999999.99', '99999999.99'],
            'largest with zeros before' => ['0099999999.99', '99999999.99'],
            'spaces around' => [" 12.5\n", '12.50'],
        ];
    }

    #[DataProvider('invalidQuantities')]
    public function testInvalidQuantities(mixed $value, string $error): void
    {
        self::assertSame($error, Quantity::check($value));
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function invalidQuantities(): array
    {
        return [
            'null' => [null, self::MISSING],
            'empty' => ['', self::MISSING],
            'only spaces' => [" \n ", self::MISSING],
            'comma' => ['12,50', self::NOT_A_NUMBER],
            'exponent as text' => ['1e3', self::NOT_A_NUMBER],
            'plus sign' => ['+5', self::NOT_A_NUMBER],
            'nothing before the point' => ['.5', self::NOT_A_NUMBER],
            'nothing after the point' => ['5.', self::NOT_A_NUMBER],
            'two points' => ['1.2.3', self::NOT_A_NUMBER],
            'space inside' => ['1 000', self::NOT_A_NUMBER],
            'word' => ['abc', self::NOT_A_NUMBER],
            'true' => [true, self::NOT_A_NUMBER],
            'false' => [false, self::NOT_A_NUMBER],
            'list' => [['12'], self::NOT_A_NUMBER],
            'empty list' => [[], self::NOT_A_NUMBER],
            'negative' => ['-1', self::NOT_POSITIVE],
            'negative integer' => [-1, self::NOT_POSITIVE],
            'zero' => ['0', self::NOT_POSITIVE],
            'zero as integer' => [0, self::NOT_POSITIVE],
            'zero with decimals' => ['0.00', self::NOT_POSITIVE],
            'negative zero' => ['-0', self::NOT_POSITIVE],
            'negative zero as float' => [-0.0, self::NOT_POSITIVE],
            'too large' => ['100000000', self::TOO_LARGE],
            'too large as integer' => [100000000, self::TOO_LARGE],
            'three decimals' => ['0.001', self::TOO_MANY_DECIMALS],
            'zero as third decimal' => ['12.500', self::TOO_MANY_DECIMALS],
            'three decimals as float' => [12.345, self::TOO_MANY_DECIMALS],
            // Pasarlo a texto con (string) daría "12".
            'float with 15 decimals' => [12.000000000000002, self::TOO_MANY_DECIMALS],
            // Cumplen dos casos: gana el primero de la tabla.
            'negative with three decimals' => ['-0.001', self::NOT_POSITIVE],
            'three zeros' => ['0.000', self::NOT_POSITIVE],
            'too large with three decimals' => ['99999999.991', self::TOO_LARGE],
            // Vale lo mismo que el máximo: no es muy grande.
            'largest with an extra zero' => ['99999999.990', self::TOO_MANY_DECIMALS],
            'large float with exponent' => [1.0e+25, self::TOO_LARGE],
            'small float with exponent' => [1.0e-7, self::TOO_MANY_DECIMALS],
            'negative float with exponent' => [-1.0e-7, self::NOT_POSITIVE],
            'larger than a float' => [json_decode('1e999'), self::TOO_LARGE],
            'negative larger than a float' => [json_decode('-1e999'), self::NOT_POSITIVE],
        ];
    }

    public function testHasDecimals(): void
    {
        self::assertTrue(Quantity::hasDecimals('12.50'));
        self::assertTrue(Quantity::hasDecimals('12.05'));
        self::assertFalse(Quantity::hasDecimals('12.00'));
        self::assertFalse(Quantity::hasDecimals('100.00'));
    }
}
