<?php

// Rutas de los productos: pasan el pedido al servicio y arman la respuesta.

declare(strict_types=1);

namespace App\Catalogs;

use App\Http\ApiTime;
use App\Http\Request;
use App\Http\Response;

/**
 * El contrato está en docs/api/catalogos.md y las reglas, en ProductService.
 */
final class ProductController
{
    public function __construct(private readonly ProductService $products)
    {
    }

    public function list(Request $request): Response
    {
        $result = $this->products->list(
            [
                'is_active' => $request->query('is_active'),
                'q' => $request->query('q'),
            ],
            $request->query('page'),
            $request->query('per_page'),
        );

        return Response::list(
            array_map(self::product(...), $result['products']),
            $result['page'],
            $result['per_page'],
            $result['total'],
        );
    }

    public function create(Request $request): Response
    {
        return Response::created(self::product($this->products->create($request->json())));
    }

    /**
     * @param array<string, string> $params
     */
    public function show(Request $request, array $params): Response
    {
        return Response::data(self::product($this->products->find((int) $params['id'])));
    }

    /**
     * @param array<string, string> $params
     */
    public function update(Request $request, array $params): Response
    {
        // Se busca antes de leer el cuerpo: si el producto no existe, la
        // respuesta es 404 aunque el JSON esté mal formado.
        $id = $this->products->find((int) $params['id'])->id;

        return Response::data(self::product($this->products->update($id, $request->json())));
    }

    /**
     * Nombra cada campo: uno que se agregue a Product no sale por su cuenta.
     *
     * @return array<string, array<string, bool|int|string>|bool|int|string>
     */
    private static function product(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'default_unit_id' => $product->unit['id'],
            'unit' => [
                'id' => $product->unit['id'],
                'name' => $product->unit['name'],
                'symbol' => $product->unit['symbol'],
                'allows_decimals' => $product->unit['allows_decimals'],
            ],
            'is_active' => $product->isActive,
            'production_count' => $product->productionCount,
            'created_at' => ApiTime::format($product->createdAt),
        ];
    }
}
