<?php

// Revisa los datos de una sección al crearla y al editarla.

declare(strict_types=1);

namespace App\Catalogs;

use App\Http\ApiError;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Las reglas y los mensajes están en docs/api/catalogos.md.
 *
 * Como UnitInput, entrega los errores junto con los valores que sí sirven, para
 * que SectionService busque repetidos y responda todo en un solo 422.
 */
final readonly class SectionInput
{
    /** Lo que cabe en sections.name. */
    private const NAME_LENGTH = 20;

    /** El primer curso lectivo que se registra en el sistema. */
    private const FIRST_SCHOOL_YEAR = 2026;

    private const CREATE_FIELDS = ['name', 'school_year'];

    /** Sin school_year: cambiarlo movería de año los registros de la sección. */
    private const UPDATE_FIELDS = ['name', 'is_active'];

    /**
     * @param array{name?: string, school_year?: int, is_active?: bool} $values
     *     Los campos que cumplen las reglas.
     * @param array<string, string> $errors Un mensaje por cada campo que no.
     */
    private function __construct(public array $values, public array $errors)
    {
    }

    /**
     * @param array<string, mixed> $input
     * @param int $now Hora actual en segundos; de ella sale el último curso
     *     lectivo que se acepta.
     */
    public static function forCreate(array $input, int $now): self
    {
        return self::check($input, self::CREATE_FIELDS, self::lastSchoolYear($now));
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
     * @param int|null $lastSchoolYear Solo hace falta si $names trae
     *     school_year.
     */
    private static function check(array $input, array $names, ?int $lastSchoolYear = null): self
    {
        $values = [];
        $errors = [];

        foreach ($names as $name) {
            $value = $input[$name] ?? null;

            if ($name === 'name') {
                // Un valor que no es texto se trata como si faltara.
                $value = is_string($value) ? self::cleanName($value) : '';
            }

            $error = match ($name) {
                'name' => self::checkName($value),
                'school_year' => self::checkSchoolYear($value, $lastSchoolYear),
                'is_active' => is_bool($value) ? null : 'Indique si la sección está activa.',
            };

            if ($error === null) {
                $values[$name] = $value;
            } else {
                $errors[$name] = $error;
            }
        }

        return new self($values, $errors);
    }

    /**
     * Deja un solo espacio donde hay varios: en pantalla se ven igual, y «9 A»
     * podría quedar dos veces.
     */
    private static function cleanName(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    private static function checkName(string $name): ?string
    {
        return match (true) {
            $name === '' => 'Escriba la sección.',
            mb_strlen($name, 'UTF-8') > self::NAME_LENGTH => 'La sección es muy larga. Use hasta 20 caracteres.',
            default => null,
        };
    }

    private static function checkSchoolYear(mixed $year, int $last): ?string
    {
        return match (true) {
            $year === null, $year === '' => 'Escriba el curso lectivo.',
            !is_int($year), $year < self::FIRST_SCHOOL_YEAR, $year > $last
                => 'Use un año desde 2026 hasta el año siguiente al actual.',
            default => null,
        };
    }

    /**
     * El año siguiente al actual en Costa Rica: con UTC, cambiaría seis horas
     * antes.
     */
    private static function lastSchoolYear(int $now): int
    {
        $today = (new DateTimeImmutable("@{$now}"))->setTimezone(new DateTimeZone('America/Costa_Rica'));

        return (int) $today->format('Y') + 1;
    }
}
