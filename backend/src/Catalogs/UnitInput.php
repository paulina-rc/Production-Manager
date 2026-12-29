<?php

// Revisa los datos de una unidad al crearla y al editarla.

declare(strict_types=1);

namespace App\Catalogs;

use App\Http\ApiError;

/**
 * Las reglas y los mensajes están en docs/api/catalogos.md.
 *
 * No lanza los errores de los campos: los entrega junto con los valores que sí
 * sirven, para que UnitService busque repetidos en esos y responda todo en un
 * solo 422.
 */
final readonly class UnitInput
{
    /** Lo que cabe en units.name y units.symbol. */
    private const NAME_LENGTH = 50;
    private const SYMBOL_LENGTH = 10;

    private const CREATE_FIELDS = ['name', 'symbol', 'allows_decimals'];
    private const UPDATE_FIELDS = ['name', 'symbol', 'allows_decimals', 'is_active'];

    /**
     * @param array{name?: string, symbol?: string, allows_decimals?: bool, is_active?: bool} $values
     *     Los campos que cumplen las reglas.
     * @param array<string, string> $errors Un mensaje por cada campo que no.
     */
    private function __construct(public array $values, public array $errors)
    {
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function forCreate(array $input): self
    {
        return self::check($input, self::CREATE_FIELDS);
    }

    /**
     * Revisa solo los campos que llegaron.
     *
     * @param array<string, mixed> $input
     * @throws ApiError 400 si no llegó ninguno.
     */
    public static function forUpdate(array $input): self
    {
        // Con array_key_exists y no isset: un null es un dato no válido, no un
        // campo que falta.
        $names = array_filter(
            self::UPDATE_FIELDS,
            static fn (string $name): bool => array_key_exists($name, $input),
        );

        if ($names === []) {
            throw ApiError::badRequest('Indique al menos un dato para cambiar.');
        }

        return self::check($input, $names);
    }

    /**
     * Lo que no está en $names se ignora.
     *
     * @param array<string, mixed> $input
     * @param array<string> $names
     */
    private static function check(array $input, array $names): self
    {
        $values = [];
        $errors = [];

        foreach ($names as $name) {
            $value = $input[$name] ?? null;
            // Un valor que no es texto se trata como si faltara.
            $text = is_string($value) ? trim($value) : '';

            $error = match ($name) {
                'name' => self::checkName($text),
                'symbol' => self::checkSymbol($text),
                'allows_decimals' => is_bool($value) ? null : 'Indique si la unidad acepta decimales.',
                'is_active' => is_bool($value) ? null : 'Indique si la unidad está activa.',
            };

            if ($error === null) {
                $values[$name] = is_bool($value) ? $value : $text;
            } else {
                $errors[$name] = $error;
            }
        }

        return new self($values, $errors);
    }

    private static function checkName(string $name): ?string
    {
        return match (true) {
            $name === '' => 'Escriba el nombre.',
            mb_strlen($name, 'UTF-8') > self::NAME_LENGTH => 'El nombre es muy largo. Use hasta 50 caracteres.',
            default => null,
        };
    }

    private static function checkSymbol(string $symbol): ?string
    {
        return match (true) {
            $symbol === '' => 'Escriba la abreviatura.',
            mb_strlen($symbol, 'UTF-8') > self::SYMBOL_LENGTH => 'La abreviatura es muy larga. Use hasta 10 caracteres.',
            default => null,
        };
    }
}
