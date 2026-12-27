<?php

// Comprueba qué contraseñas se aceptan y qué mensaje recibe cada rechazo.

declare(strict_types=1);

namespace App\Tests\Unit\Auth;

use App\Auth\PasswordRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PasswordRulesTest extends TestCase
{
    private const NOT_ALLOWED = 'La contraseña contiene caracteres no permitidos.';
    private const TOO_SHORT = 'La contraseña debe tener al menos 10 caracteres.';
    private const TOO_LONG = 'La contraseña es muy larga. Use hasta 72 caracteres; las tildes y la ñ cuentan por dos.';
    private const NO_LETTER = 'La contraseña debe tener al menos una letra.';
    private const NO_NUMBER = 'La contraseña debe tener al menos un número.';

    #[DataProvider('validPasswords')]
    public function testAcceptsValidPassword(string $password): void
    {
        self::assertNull(PasswordRules::check($password));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function validPasswords(): array
    {
        return [
            'letters and numbers' => ['ejemplo2026'],
            // Solo se rechaza el nulo, no los demás caracteres de control.
            'other control character' => ["ejemplo\t2026"],
            'exactly 10 characters' => ['abcdefghi1'],
            'exactly 72 bytes' => [str_repeat('a', 71) . '1'],
            // 35 ñ son 70 bytes: 37 caracteres en total.
            'exactly 72 bytes with ñ' => [str_repeat('ñ', 35) . 'a1'],
            'only accented letters' => ['áéíóúñáéí1'],
            // Sin los espacios quedarían 8 caracteres.
            'outer spaces count' => [' abcdefg1 '],
        ];
    }

    #[DataProvider('invalidPasswords')]
    public function testRejectsInvalidPasswordWithMessage(string $password, string $message): void
    {
        self::assertSame($message, PasswordRules::check($password));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidPasswords(): array
    {
        return [
            'null character at the start' => ["\0ejemplo2026", self::NOT_ALLOWED],
            'null character in the middle' => ["ejemplo\x002026", self::NOT_ALLOWED],
            'null character at the end' => ["ejemplo2026\0", self::NOT_ALLOWED],
            // También es corta: el nulo se revisa primero.
            'only a null character' => ["\0", self::NOT_ALLOWED],
            'empty' => ['', self::TOO_SHORT],
            '9 characters' => ['abcdefgh1', self::TOO_SHORT],
            // Son 17 bytes: contando bytes, pasaría.
            '9 characters with ñ' => [str_repeat('ñ', 8) . '1', self::TOO_SHORT],
            '73 bytes' => [str_repeat('a', 72) . '1', self::TOO_LONG],
            // Son 37 caracteres: contando caracteres, pasaría.
            '73 bytes with ñ' => [str_repeat('ñ', 36) . '1', self::TOO_LONG],
            // Sin los espacios quedarían 71 bytes.
            '73 bytes with outer spaces' => [' ' . str_repeat('a', 70) . '1 ', self::TOO_LONG],
            'only letters' => ['abcdefghij', self::NO_NUMBER],
            'only accented letters' => ['áéíóúñáéíó', self::NO_NUMBER],
            'only numbers' => ['1234567890', self::NO_LETTER],
            'only spaces' => ['          ', self::NO_LETTER],
        ];
    }
}
