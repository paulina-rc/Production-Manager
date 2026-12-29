<?php

// Filtros y página que se piden al listar las cuentas, ya revisados.

declare(strict_types=1);

namespace App\Users;

use App\Auth\Role;
use App\Http\ApiError;
use App\Http\ListFilters;

/**
 * Los valores y los mensajes están en docs/api/cuentas.md.
 */
final readonly class UserFilters
{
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
        $validRole = Role::tryFrom($role);
        $errors = $role !== '' && $validRole === null ? ['role' => 'Elija un rol válido.'] : [];
        $common = ListFilters::fromQuery($filters, $page, $perPage, $errors);

        return new self($validRole, $common->isActive, $common->search, $common->page, $common->perPage);
    }
}
