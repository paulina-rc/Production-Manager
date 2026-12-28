<?php

// Filtros y página que se piden al listar las secciones, ya revisados.

declare(strict_types=1);

namespace App\Catalogs;

use App\Http\ApiError;
use App\Http\ListFilters;

/**
 * Los valores y los mensajes están en docs/api/catalogos.md.
 */
final readonly class SectionFilters
{
    /**
     * Un filtro en null no se aplica.
     */
    private function __construct(
        public ?int $schoolYear,
        public ?bool $isActive,
        public int $page,
        public int $perPage,
    ) {
    }

    /**
     * Recibe los textos como vienen en la dirección. Uno vacío es igual a no
     * mandarlo.
     *
     * @param array<string, string|null> $filters school_year e is_active. Los
     *     demás se ignoran, también q.
     * @throws ApiError 422 con todos los valores que no sirven.
     */
    public static function fromQuery(array $filters, ?string $page, ?string $perPage): self
    {
        $schoolYear = $filters['school_year'] ?? '';
        $errors = $schoolYear === '' || preg_match('/^[0-9]{4}$/D', $schoolYear) === 1
            ? []
            : ['school_year' => 'Escriba un año, como 2026.'];
        $common = ListFilters::fromQuery(['is_active' => $filters['is_active'] ?? null], $page, $perPage, $errors);

        return new self(
            $schoolYear === '' ? null : (int) $schoolYear,
            $common->isActive,
            $common->page,
            $common->perPage,
        );
    }
}
