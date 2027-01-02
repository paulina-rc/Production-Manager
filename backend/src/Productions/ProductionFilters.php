<?php

// Filtros y página que se piden al listar las producciones, ya revisados.

declare(strict_types=1);

namespace App\Productions;

use App\Http\ApiError;
use App\Http\ListFilters;

/**
 * Los valores y los mensajes están en docs/api/producciones.md.
 */
final readonly class ProductionFilters
{
    private const STATUSES = ['registered', 'edited', 'voided'];

    /**
     * Un filtro en null no se aplica.
     */
    private function __construct(
        public ?string $dateFrom,
        public ?string $dateTo,
        public ?int $productId,
        public ?int $sectionId,
        public ?string $status,
        public ?int $personId,
        public int $page,
        public int $perPage,
    ) {
    }

    /**
     * Recibe los textos como vienen en la dirección. Uno vacío es igual a no
     * mandarlo.
     *
     * @param array<string, string|null> $filters date_from, date_to, product_id,
     *     section_id, status y person_id. Los demás se ignoran.
     * @throws ApiError 422 con todos los valores que no sirven.
     */
    public static function fromQuery(array $filters, ?string $page, ?string $perPage): self
    {
        // Sin los vacíos: así, los que quedan son los que hay que revisar.
        $given = array_filter($filters, static fn (?string $value): bool => $value !== null && $value !== '');
        $common = ListFilters::fromQuery([], $page, $perPage, self::errors($given));

        return new self(
            $given['date_from'] ?? null,
            $given['date_to'] ?? null,
            self::toId($given['product_id'] ?? null),
            self::toId($given['section_id'] ?? null),
            $given['status'] ?? null,
            self::toId($given['person_id'] ?? null),
            $common->page,
            $common->perPage,
        );
    }

    /**
     * @param array<string, string> $given Los filtros que no están vacíos.
     * @return array<string, string> Un mensaje por cada uno que no sirve.
     */
    private static function errors(array $given): array
    {
        $errors = [];

        foreach ($given as $name => $value) {
            $errors[$name] = match ($name) {
                'date_from', 'date_to' => ProductionDate::isReal($value) ? null : 'La fecha no es válida.',
                'product_id' => self::isId($value) ? null : 'Elija un producto válido.',
                'section_id' => self::isId($value) ? null : 'Elija una sección válida.',
                'status' => in_array($value, self::STATUSES, true) ? null : 'Elija un estado válido.',
                'person_id' => self::isId($value) ? null : 'Elija una persona válida.',
                default => null,
            };
        }

        $errors = array_filter($errors);
        $areDatesValid = isset($given['date_from'], $given['date_to'])
            && !isset($errors['date_from'])
            && !isset($errors['date_to']);

        // En YYYY-MM-DD, el orden del texto es el de las fechas.
        if ($areDatesValid && strcmp($given['date_from'], $given['date_to']) > 0) {
            $errors['date_from'] = 'La fecha inicial no puede ser posterior a la final.';
        }

        return $errors;
    }

    private static function isId(string $value): bool
    {
        return preg_match('/^[1-9][0-9]*$/D', $value) === 1;
    }

    /**
     * Un número que no cabe en un entero queda en el más grande que cabe. Ningún
     * id llega ahí, así que la lista sale vacía, como con cualquiera que no
     * existe.
     */
    private static function toId(?string $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
