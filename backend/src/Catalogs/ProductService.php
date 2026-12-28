<?php

// Administración de productos: listar, crear, editar, activar y desactivar.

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
 *
 * Para que nunca quede un producto activo con una unidad inactiva, sigue el
 * protocolo de UnitRepository::lockIsActive().
 */
final class ProductService
{
    private const NAME_TAKEN = ['name' => 'Ya hay un producto con ese nombre.'];
    private const UNIT_NOT_ACTIVE = ['default_unit_id' => 'Elija una unidad activa.'];

    private readonly ProductRepository $products;
    private readonly UnitRepository $units;

    /** @var Closure(): int */
    private readonly Closure $clock;

    /**
     * @param (Closure(): int)|null $clock Hora actual en segundos. Se puede
     *     cambiar para que las pruebas no dependan de la hora real.
     */
    public function __construct(private readonly Connection $connection, ?Closure $clock = null)
    {
        $this->products = new ProductRepository($connection);
        $this->units = new UnitRepository($connection);
        $this->clock = $clock ?? time(...);
    }

    /**
     * Recibe los textos como vienen en la dirección.
     *
     * @param array<string, string|null> $filters is_active y q.
     * @return array{products: list<Product>, page: int, per_page: int, total: int}
     * @throws ApiError 422 si algún valor no sirve.
     */
    public function list(array $filters = [], ?string $page = null, ?string $perPage = null): array
    {
        $valid = ListFilters::fromQuery($filters, $page, $perPage, []);

        return [...$this->products->list($valid), 'page' => $valid->page, 'per_page' => $valid->perPage];
    }

    /**
     * @throws ApiError 404 si no existe.
     */
    public function find(int $id): Product
    {
        return $this->products->find($id) ?? throw ApiError::notFound();
    }

    /**
     * @param array<string, mixed> $input name y default_unit_id.
     * @throws ApiError 422 si algún dato no sirve, el nombre se repite o la
     *     unidad no está activa.
     */
    public function create(array $input): Product
    {
        $data = ProductInput::forCreate($input);

        return $this->saving(function () use ($data): Product {
            $unitId = $data->values['default_unit_id'] ?? null;
            // Va antes que cualquier otra consulta, para que las siguientes vean
            // lo que guardó el pedido al que este esperó.
            $isUnitValid = $unitId === null || $this->units->lockIsActive($unitId) === true;
            $this->check($data, $isUnitValid);

            return $this->find($this->products->create($data->values['name'], $unitId, ($this->clock)()));
        });
    }

    /**
     * @param array<string, mixed> $input name, default_unit_id e is_active; al
     *     menos uno.
     * @return Product El producto ya cambiado.
     * @throws ApiError 404 si no existe; 400 si no hay nada que cambiar; 422 si
     *     algún dato no sirve, el nombre se repite o la unidad nueva no está
     *     activa; 409 si se reactiva y su unidad está inactiva.
     */
    public function update(int $id, array $input): Product
    {
        return $this->saving(function () use ($id, $input): Product {
            // Siempre se bloquea primero el producto y después la unidad. No se
            // traba con UnitService, que va al revés, porque ese bloquea la
            // unidad y lee los productos sin bloquearlos: nunca espera por un
            // producto, así que dos pedidos no pueden esperarse entre sí.
            //
            // También va primero el 404, aunque los datos tampoco sirvan.
            $current = $this->products->lock($id) ?? throw ApiError::notFound();
            $data = ProductInput::forUpdate($input);

            $unitId = $data->values['default_unit_id'] ?? $current['default_unit_id'];
            $isNewUnit = $unitId !== $current['default_unit_id'];
            $isReactivated = !$current['is_active'] && ($data->values['is_active'] ?? false);

            // En los demás casos la unidad no importa: un producto inactivo se
            // puede corregir aunque la suya también lo esté.
            $needsActiveUnit = $isNewUnit || $isReactivated;
            $isUnitValid = !$needsActiveUnit || $this->units->lockIsActive($unitId) === true;
            $this->check($data, $isUnitValid || !$isNewUnit, $id);

            if (!$isUnitValid) {
                // La unidad es la que ya tenía: el pedido no trae un campo que
                // marcar.
                throw self::unitInactive();
            }

            $this->products->update($id, $data->values, ($this->clock)());

            return $this->find($id);
        });
    }

    /**
     * Responde juntos los errores de forma y los que necesitan la base, para que
     * la persona los corrija todos de una vez.
     *
     * @param bool $isUnitValid Si la unidad del pedido, cuando viene una, existe
     *     y está activa.
     * @param int|null $exceptId El producto que se edita.
     * @throws ApiError 422 si hay algún error.
     */
    private function check(ProductInput $data, bool $isUnitValid, ?int $exceptId = null): void
    {
        $name = $data->values['name'] ?? null;
        $isNameTaken = $name !== null && $this->products->nameExists($name, $exceptId);

        $errors = [
            ...($isNameTaken ? self::NAME_TAKEN : []),
            ...($isUnitValid ? [] : self::UNIT_NOT_ACTIVE),
            ...$data->errors,
        ];

        if ($errors !== []) {
            throw ApiError::validationFailed($errors);
        }
    }

    /**
     * Guarda en una transacción. Entre check() y el guardado, otro pedido puede
     * tomar el mismo nombre: ahí decide el índice único, y la persona recibe el
     * mismo error.
     *
     * @param callable(): Product $save
     */
    private function saving(callable $save): Product
    {
        try {
            return $this->connection->transaction($save);
        } catch (PDOException $error) {
            throw DuplicateKey::indexName($error) === 'uq_products_name'
                ? ApiError::validationFailed(self::NAME_TAKEN)
                : $error;
        }
    }

    private static function unitInactive(): ApiError
    {
        return ApiError::custom(
            409,
            'unit_inactive',
            'La unidad de este producto está inactiva. Actívela o elija otra antes de activar el producto.',
        );
    }
}
