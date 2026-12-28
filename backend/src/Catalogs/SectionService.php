<?php

// Administración de secciones: listar, crear, editar, activar y desactivar.

declare(strict_types=1);

namespace App\Catalogs;

use App\Database\Connection;
use App\Database\DuplicateKey;
use App\Http\ApiError;
use Closure;
use PDOException;

/**
 * Las reglas están en docs/api/catalogos.md. No revisa el rol de quien hace el
 * pedido: eso le toca a la guardia, antes de llegar aquí.
 */
final class SectionService
{
    private const NAME_TAKEN = ['name' => 'Ya existe esa sección en ese curso lectivo.'];

    private readonly SectionRepository $sections;

    /** @var Closure(): int */
    private readonly Closure $clock;

    /**
     * @param (Closure(): int)|null $clock Hora actual en segundos. Se puede
     *     cambiar para que las pruebas no dependan de la hora real.
     */
    public function __construct(private readonly Connection $connection, ?Closure $clock = null)
    {
        $this->sections = new SectionRepository($connection);
        $this->clock = $clock ?? time(...);
    }

    /**
     * Recibe los textos como vienen en la dirección.
     *
     * @param array<string, string|null> $filters school_year e is_active.
     * @return array{sections: list<Section>, page: int, per_page: int, total: int}
     * @throws ApiError 422 si algún valor no sirve.
     */
    public function list(array $filters = [], ?string $page = null, ?string $perPage = null): array
    {
        $valid = SectionFilters::fromQuery($filters, $page, $perPage);

        return [...$this->sections->list($valid), 'page' => $valid->page, 'per_page' => $valid->perPage];
    }

    /**
     * @throws ApiError 404 si no existe.
     */
    public function find(int $id): Section
    {
        return $this->sections->find($id) ?? throw ApiError::notFound();
    }

    /**
     * @param array<string, mixed> $input name y school_year.
     * @throws ApiError 422 si algún dato no sirve o la sección ya existe en ese
     *     curso lectivo.
     */
    public function create(array $input): Section
    {
        $data = SectionInput::forCreate($input, ($this->clock)());
        $values = $this->validated($data, $data->values['school_year'] ?? null);

        $id = self::saving(fn (): int => $this->sections->create(
            $values['name'],
            $values['school_year'],
            ($this->clock)(),
        ));

        return $this->find($id);
    }

    /**
     * @param array<string, mixed> $input name e is_active; al menos uno. El
     *     curso lectivo no se edita: se ignora.
     * @return Section La sección ya cambiada.
     * @throws ApiError 404 si no existe; 400 si no hay nada que cambiar; 422 si
     *     algún dato no sirve o la sección ya existe en ese curso lectivo.
     */
    public function update(int $id, array $input): Section
    {
        return self::saving(fn (): Section => $this->connection->transaction(
            function () use ($id, $input): Section {
                // Primero el 404, aunque los datos tampoco sirvan.
                $current = $this->sections->lock($id) ?? throw ApiError::notFound();
                $changes = $this->validated(SectionInput::forUpdate($input), $current->schoolYear, $id);
                $this->sections->update($id, $changes, ($this->clock)());

                return $this->find($id);
            },
        ));
    }

    /**
     * Busca si la sección ya existe y lo responde junto con los demás errores.
     *
     * @param int|null $schoolYear Dónde buscarla; null si el del pedido no
     *     sirve, y entonces no se busca.
     * @param int|null $exceptId La sección que se edita.
     * @return array{name?: string, school_year?: int, is_active?: bool}
     * @throws ApiError 422 si hay algún error.
     */
    private function validated(SectionInput $input, ?int $schoolYear, ?int $exceptId = null): array
    {
        $name = $input->values['name'] ?? null;
        $isTaken = $name !== null
            && $schoolYear !== null
            && $this->sections->exists($name, $schoolYear, $exceptId);
        $errors = [...($isTaken ? self::NAME_TAKEN : []), ...$input->errors];

        if ($errors !== []) {
            throw ApiError::validationFailed($errors);
        }

        return $input->values;
    }

    /**
     * Entre validated() y el guardado, otro pedido puede crear la misma sección.
     * Ahí decide el índice único, y la persona recibe el mismo error.
     *
     * @template T
     * @param callable(): T $save
     * @return T
     */
    private static function saving(callable $save): mixed
    {
        try {
            return $save();
        } catch (PDOException $error) {
            throw DuplicateKey::indexName($error) === 'uq_sections_school_year_name'
                ? ApiError::validationFailed(self::NAME_TAKEN)
                : $error;
        }
    }
}
