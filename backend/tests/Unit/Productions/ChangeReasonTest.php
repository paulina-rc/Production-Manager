<?php

// Comprueba qué motivos se aceptan y qué mensaje lleva cada error.

declare(strict_types=1);

namespace App\Tests\Unit\Productions;

use App\Http\ApiError;
use App\Productions\ChangeReason;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ChangeReasonTest extends TestCase
{
    private const MISSING = 'Escriba el motivo.';
    private const TOO_LONG = 'El motivo es muy largo. Use hasta 500 caracteres.';

    #[DataProvider('validReasons')]
    public function testValidReasons(string $value, string $expected): void
    {
        self::assertSame($expected, ChangeReason::fromInput(['reason' => $value, 'quantity' => 'x']));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function validReasons(): array
    {
        // Cada ñ ocupa dos bytes: se cuentan los caracteres.
        $longest = str_repeat('ñ', 500);

        return [
            'spaces around' => [" \tMotivo de ejemplo \n", 'Motivo de ejemplo'],
            'line breaks inside' => ["Una línea\nOtra línea", "Una línea\nOtra línea"],
            '500 characters' => [$longest, $longest],
            '500 characters and spaces around' => ["  {$longest}  ", $longest],
            // PHP lo toma como falso, pero es un texto.
            'zero' => ['0', '0'],
        ];
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('invalidReasons')]
    public function testInvalidReasons(array $input, string $message): void
    {
        try {
            ChangeReason::fromInput($input);
        } catch (ApiError $error) {
            self::assertSame(422, $error->status());
            self::assertSame('validation_failed', $error->errorCode());
            self::assertSame(['reason' => $message], $error->fields());

            return;
        }

        self::fail('Se esperaba un ApiError.');
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidReasons(): array
    {
        return [
            'missing' => [[], self::MISSING],
            'null' => [['reason' => null], self::MISSING],
            'empty' => [['reason' => ''], self::MISSING],
            'only spaces' => [['reason' => " \n\t "], self::MISSING],
            'number' => [['reason' => 5], self::MISSING],
            'list' => [['reason' => ['Motivo de ejemplo']], self::MISSING],
            '501 characters' => [['reason' => str_repeat('ñ', 501)], self::TOO_LONG],
        ];
    }
}
