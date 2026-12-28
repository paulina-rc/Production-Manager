<?php

// Revisa los datos de un producto al crearlo y al editarlo.

declare(strict_types=1);

namespace App\Catalogs;

use App\Http\ApiError;

/**
 * Las reglas y los mensajes están en docs/api/catalogos.md.
 *
 * Como UnitInput, entrega los errores junto con los valores que sí sirven, para
 * que ProductService revise esos con la base y responda todo en un solo 422.
 */
final readonly class ProductInput
{
    /** Lo que cabe en products.name. */
    private const NAME_LENGTH = 150;

    private const CREATE_FIELDS = ['name', 'default_unit_id'];
    private const UPDATE_FIELDS = ['name', 'default_unit_id', 'is_active'];

    /**
     * @param array{name?: string, default_unit_id?: int, is_active?: bool} $values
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

            if ($name === 'name') {
                // Un valor que no es texto se trata como si faltara.
                $value = is_string($value) ? trim($value) : '';
            }

            $error = match ($name) {
                'name' => self::checkName($value),
                'default_unit_id' => is_int($value) ? null : 'Elija una unidad.',
                'is_active' => is_bool($value) ? null : 'Indique si el producto está activo.',
            };

            if ($error === null) {
                $values[$name] = $value;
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
            mb_strlen($name, 'UTF-8') > self::NAME_LENGTH => 'El nombre es muy largo. Use hasta 150 caracteres.',
            default => null,
        };
    }
}
