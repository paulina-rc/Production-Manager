<?php

// Rutas de las secciones: pasan el pedido al servicio y arman la respuesta.

declare(strict_types=1);

namespace App\Catalogs;

use App\Http\ApiTime;
use App\Http\Request;
use App\Http\Response;

/**
 * El contrato está en docs/api/catalogos.md y las reglas, en SectionService.
 */
final class SectionController
{
    public function __construct(private readonly SectionService $sections)
    {
    }

    public function list(Request $request): Response
    {
        $result = $this->sections->list(
            [
                'school_year' => $request->query('school_year'),
                'is_active' => $request->query('is_active'),
            ],
            $request->query('page'),
            $request->query('per_page'),
        );

        return Response::list(
            array_map(self::section(...), $result['sections']),
            $result['page'],
            $result['per_page'],
            $result['total'],
        );
    }

    public function create(Request $request): Response
    {
        return Response::created(self::section($this->sections->create($request->json())));
    }

    /**
     * @param array<string, string> $params
     */
    public function show(Request $request, array $params): Response
    {
        return Response::data(self::section($this->sections->find((int) $params['id'])));
    }

    /**
     * @param array<string, string> $params
     */
    public function update(Request $request, array $params): Response
    {
        // Se busca antes de leer el cuerpo: si la sección no existe, la
        // respuesta es 404 aunque el JSON esté mal formado.
        $id = $this->sections->find((int) $params['id'])->id;

        return Response::data(self::section($this->sections->update($id, $request->json())));
    }

    /**
     * Nombra cada campo: uno que se agregue a Section no sale por su cuenta.
     *
     * @return array<string, bool|int|string|null>
     */
    private static function section(Section $section): array
    {
        return [
            'id' => $section->id,
            'name' => $section->name,
            'school_year' => $section->schoolYear,
            'is_active' => $section->isActive,
            'production_count' => $section->productionCount,
            'created_at' => ApiTime::format($section->createdAt),
        ];
    }
}
