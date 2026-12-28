<?php

// Filtros y página que se piden al listar las cuentas, ya revisados.

declare(strict_types=1);

namespace App\Users;

use App\Auth\Role;
use App\Http\ApiError;

/**
 * Los valores y los mensajes están en docs/api/cuentas.md.
 */
final readonly class UserFilters
{
    private const SEARCH_LENGTH = 150;
    private const DEFAULT_PER_PAGE = 50;
    private const MAX_PER_PAGE = 100;

    /**
     * Un filtro en null no se aplica.
     */
    private function __construct(
        public ?Role $role,
        public ?bool $isActive,
        public ?string $search,
        public int $page,
        public int $perPage,
    ) {
    }

    /**
     * Recibe los textos como vienen en la dirección. Uno vacío es igual a no
     * mandarlo.
     *
     * @param array<string, string|null> $filters role, is_active y q.
     * @throws ApiError 422 con todos los valores que no sirven.
     */
    public static function fromQuery(array $filters, ?string $page, ?string $perPage): self
    {
        $role = $filters['role'] ?? '';
        $isActive = $filters['is_active'] ?? '';
        // La dirección, a diferencia del JSON, puede traer bytes que no son
        // UTF-8, y la base fallaría al compararlos.
        $search = trim(mb_scrub($filters['q'] ?? '', 'UTF-8'));
        $pageNumber = self::number($page, 1, PHP_INT_MAX);
        $perPageNumber = self::number($perPage, self::DEFAULT_PER_PAGE, self::MAX_PER_PAGE);

        $errors = array_filter([
            'role' => $role !== '' && Role::tryFrom($role) === null ? 'Elija un rol válido.' : null,
            'is_active' => in_array($isActive, ['', 'true', 'false'], true) ? null : 'Use true o false.',
            'q' => mb_strlen($search, 'UTF-8') > self::SEARCH_LENGTH
                ? 'La búsqueda es muy larga. Use hasta 150 caracteres.'
                : null,
            'page' => $pageNumber === null ? 'La página debe ser un número desde 1.' : null,
            'per_page' => $perPageNumber === null ? 'Use un número de 1 a 100.' : null,
        ]);

        if ($errors !== []) {
            throw ApiError::validationFailed($errors);
        }

        return new self(
            Role::tryFrom($role),
            $isActive === '' ? null : $isActive === 'true',
            $search === '' ? null : $search,
            $pageNumber,
            $perPageNumber,
        );
    }

    /**
     * @return int|null null si no es un número entero entre 1 y $max.
     */
    private static function number(?string $value, int $default, int $max): ?int
    {
        if ($value === null || $value === '') {
            return $default;
        }

        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]);

        return $number === false ? null : $number;
    }
}
