<?php

// Rutas de las unidades: pasan el pedido al servicio y arman la respuesta.

declare(strict_types=1);

namespace App\Catalogs;

use App\Http\ApiTime;
use App\Http\Request;
use App\Http\Response;

/**
 * El contrato está en docs/api/catalogos.md y las reglas, en UnitService.
 */
final class UnitController
{
    public function __construct(private readonly UnitService $units)
    {
    }

    public function list(Request $request): Response
    {
        $result = $this->units->list(
            ['is_active' => $request->query('is_active')],
            $request->query('page'),
            $request->query('per_page'),
        );

        return Response::list(
            array_map(self::unit(...), $result['units']),
            $result['page'],
            $result['per_page'],
            $result['total'],
        );
    }

    public function create(Request $request): Response
    {
        return Response::created(self::unit($this->units->create($request->json())));
    }

    /**
     * @param array<string, string> $params
     */
    public function show(Request $request, array $params): Response
    {
        return Response::data(self::unit($this->units->find((int) $params['id'])));
    }

    /**
     * @param array<string, string> $params
     */
    public function update(Request $request, array $params): Response
    {
        // Se busca antes de leer el cuerpo: si la unidad no existe, la respuesta
        // es 404 aunque el JSON esté mal formado.
        $id = $this->units->find((int) $params['id'])->id;

        return Response::data(self::unit($this->units->update($id, $request->json())));
    }

    /**
     * Nombra cada campo: uno que se agregue a Unit no sale por su cuenta.
     *
     * @return array<string, bool|int|string>
     */
    private static function unit(Unit $unit): array
    {
        return [
            'id' => $unit->id,
            'name' => $unit->name,
            'symbol' => $unit->symbol,
            'allows_decimals' => $unit->allowsDecimals,
            'is_active' => $unit->isActive,
            'product_count' => $unit->productCount,
            'created_at' => ApiTime::format($unit->createdAt),
        ];
    }
}
