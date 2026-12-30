<?php

// Revisa los datos de una producción al registrarla y al editarla.

declare(strict_types=1);

namespace App\Productions;

use App\Http\ApiError;

/**
 * Las reglas y los mensajes están en docs/api/producciones.md.
 *
 * Entrega los errores junto con los valores que sí sirven, para que el servicio
 * revise esos con la base y responda todo en un solo 422. Al servicio le toca
 * lo que esta clase no puede saber: que el producto, la sección y la persona
 * existan y estén activos, que la sección sea del año de la fecha y que la
 * unidad acepte decimales.
 */
final readonly class ProductionInput
{
    private const RAW_MATERIALS_LENGTH = 2000;

    /** Los mismos al registrar y al editar. */
    private const FIELDS = [
        'production_date',
        'product_id',
        'section_id',
        'quantity',
        'raw_materials',
        'processed_by',
    ];

    /**
     * @param array{
     *     production_date?: string,
     *     product_id?: int,
     *     section_id?: int,
     *     quantity?: string,
     *     raw_materials?: string,
     *     processed_by?: int
     * } $values Los campos que cumplen las reglas.
     * @param array<string, string> $errors Un mensaje por cada campo que no.
     */
    private function __construct(public array $values, public array $errors)
    {
    }

    /**
     * @param array<string, mixed> $input
     * @param int $now Hora actual en segundos; de ella sale el día de hoy.
     */
    public static function forCreate(array $input, int $now): self
    {
        return self::check($input, self::FIELDS, $now);
    }

    /**
     * Revisa solo los campos que llegaron.
     *
     * @param array<string, mixed> $input
     * @param int $now Hora actual en segundos; de ella sale el día de hoy.
     * @throws ApiError 400 si no llegó ninguno.
     */
    public static function forUpdate(array $input, int $now): self
    {
        // Con array_key_exists y no isset: un null es un dato no válido, no un
        // campo que falta.
        $names = array_filter(
            self::FIELDS,
            static fn (string $name): bool => array_key_exists($name, $input),
        );

        if ($names === []) {
            throw ApiError::badRequest('Indique al menos un dato para cambiar.');
        }

        return self::check($input, $names, $now);
    }

    /**
     * Lo que no está en $names se ignora.
     *
     * @param array<string, mixed> $input
     * @param array<string> $names
     */
    private static function check(array $input, array $names, int $now): self
    {
        $values = [];
        $errors = [];

        foreach ($names as $name) {
            $value = $input[$name] ?? null;

            if ($name === 'raw_materials') {
                // Un valor que no es texto se trata como si faltara.
                $value = is_string($value) ? trim($value) : '';
            }

            $error = match ($name) {
                'production_date' => ProductionDate::check($value, $now),
                'product_id' => is_int($value) ? null : 'Elija un producto.',
                'section_id' => is_int($value) ? null : 'Elija una sección.',
                'quantity' => Quantity::check($value),
                'raw_materials' => self::checkRawMaterials($value),
                'processed_by' => is_int($value) ? null : 'Elija quién la procesó.',
            };

            if ($error === null) {
                $values[$name] = $name === 'quantity' ? Quantity::normalize($value) : $value;
            } else {
                $errors[$name] = $error;
            }
        }

        return new self($values, $errors);
    }

    private static function checkRawMaterials(string $text): ?string
    {
        return match (true) {
            $text === '' => 'Escriba la materia prima.',
            mb_strlen($text, 'UTF-8') > self::RAW_MATERIALS_LENGTH
                => 'La materia prima es muy larga. Use hasta 2000 caracteres.',
            default => null,
        };
    }
}
