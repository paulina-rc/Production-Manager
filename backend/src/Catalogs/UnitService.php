<?php

// Administración de unidades: listar, crear, editar, activar y desactivar.

declare(strict_types=1);

namespace App\Catalogs;

use App\Database\Connection;
use App\Database\DuplicateKey;
use App\Http\ApiError;
use App\Http\ListFilters;
use Closure;
use PDOException;

/**
 * Las reglas están en docs/api/catalogos.md. No revisa el rol de quien hace el
 * pedido: eso le toca a la guardia, antes de llegar aquí.
 */
final class UnitService
{
    private const NAME_TAKEN = ['name' => 'Ya hay una unidad con ese nombre.'];
    private const SYMBOL_TAKEN = ['symbol' => 'Ya hay una unidad con esa abreviatura.'];

    private readonly UnitRepository $units;

    /** @var Closure(): int */
    private readonly Closure $clock;

    /**
     * @param (Closure(): int)|null $clock Hora actual en segundos. Se puede
     *     cambiar para que las pruebas no dependan de la hora real.
     */
    public function __construct(private readonly Connection $connection, ?Closure $clock = null)
    {
        $this->units = new UnitRepository($connection);
        $this->clock = $clock ?? time(...);
    }

    /**
     * Recibe los textos como vienen en la dirección.
     *
     * @param array<string, string|null> $filters is_active. Los demás se
     *     ignoran, también q.
     * @return array{units: list<Unit>, page: int, per_page: int, total: int}
     * @throws ApiError 422 si algún valor no sirve.
     */
    public function list(array $filters = [], ?string $page = null, ?string $perPage = null): array
    {
        $valid = ListFilters::fromQuery(['is_active' => $filters['is_active'] ?? null], $page, $perPage, []);

        return [...$this->units->list($valid), 'page' => $valid->page, 'per_page' => $valid->perPage];
    }

    /**
     * @throws ApiError 404 si no existe.
     */
    public function find(int $id): Unit
    {
        return $this->units->find($id) ?? throw ApiError::notFound();
    }

    /**
     * @param array<string, mixed> $input name, symbol y allows_decimals.
     * @throws ApiError 422 si algún dato no sirve o se repite.
     */
    public function create(array $input): Unit
    {
        $data = $this->validated(UnitInput::forCreate($input));

        $id = self::saving(fn (): int => $this->units->create(
            $data['name'],
            $data['symbol'],
            $data['allows_decimals'],
            ($this->clock)(),
        ));

        return $this->find($id);
    }

    /**
     * @param array<string, mixed> $input name, symbol, allows_decimals e
     *     is_active; al menos uno.
     * @return Unit La unidad ya cambiada.
     * @throws ApiError 404 si no existe; 400 si no hay nada que cambiar; 422 si
     *     algún dato no sirve o se repite; 409 si se desactiva y la usa un
     *     producto activo, o si se le quitan los decimales y hay producciones
     *     que los llevan.
     */
    public function update(int $id, array $input): Unit
    {
        return self::saving(fn (): Unit => $this->connection->transaction(
            function () use ($id, $input): Unit {
                // Va antes que cualquier otra consulta: en InnoDB, una lectura
                // normal fija la versión de los datos que verán las siguientes,
                // y al buscar productos y producciones no se vería lo que
                // otro pedido guardó mientras este esperaba. El protocolo
                // completo está en UnitRepository::lockIsActive() y
                // lockAllowsDecimals().
                //
                // También va primero el 404, aunque los datos tampoco sirvan.
                $isActive = $this->units->lockIsActive($id) ?? throw ApiError::notFound();
                $changes = $this->validated(UnitInput::forUpdate($input), $id);
                $isDeactivated = $isActive && ($changes['is_active'] ?? true) === false;

                if ($isDeactivated && $this->units->hasActiveProducts($id)) {
                    throw self::unitInUse();
                }

                // Si ya no los aceptaba, no se le quita nada.
                $losesDecimals = ($changes['allows_decimals'] ?? true) === false
                    && $this->units->lockAllowsDecimals($id) === true;

                if ($losesDecimals && $this->units->hasDecimalQuantities($id)) {
                    throw self::unitHasDecimals();
                }

                $this->units->update($id, $changes, ($this->clock)());

                return $this->find($id);
            },
        ));
    }

    /**
     * Busca repetidos en los campos que sí sirven y los responde junto con los
     * demás errores, para que la persona los corrija todos de una vez.
     *
     * @param int|null $exceptId La unidad que se edita.
     * @return array{name?: string, symbol?: string, allows_decimals?: bool, is_active?: bool}
     * @throws ApiError 422 si hay algún error.
     */
    private function validated(UnitInput $input, ?int $exceptId = null): array
    {
        $values = $input->values;
        $isNameTaken = isset($values['name']) && $this->units->nameExists($values['name'], $exceptId);
        $isSymbolTaken = isset($values['symbol']) && $this->units->symbolExists($values['symbol'], $exceptId);

        $errors = [
            ...($isNameTaken ? self::NAME_TAKEN : []),
            ...($isSymbolTaken ? self::SYMBOL_TAKEN : []),
            ...$input->errors,
        ];

        if ($errors !== []) {
            throw ApiError::validationFailed($errors);
        }

        return $values;
    }

    /**
     * Entre validated() y el guardado, otro pedido puede tomar el mismo nombre o
     * abreviatura. Ahí decide el índice único, y la persona recibe el mismo
     * error.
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
            throw match (DuplicateKey::indexName($error)) {
                'uq_units_name' => ApiError::validationFailed(self::NAME_TAKEN),
                'uq_units_symbol' => ApiError::validationFailed(self::SYMBOL_TAKEN),
                default => $error,
            };
        }
    }

    private static function unitInUse(): ApiError
    {
        return ApiError::custom(
            409,
            'unit_in_use',
            'Hay productos activos que usan esta unidad. Cámbieles la unidad o desactívelos antes de desactivarla.',
        );
    }

    private static function unitHasDecimals(): ApiError
    {
        return ApiError::custom(
            409,
            'unit_has_decimals',
            'Hay producciones con decimales en esta unidad. Para usar solo enteros, cree otra unidad.',
        );
    }
}
