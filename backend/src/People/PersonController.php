<?php

// Ruta de las personas: lee los filtros y arma la respuesta.

declare(strict_types=1);

namespace App\People;

use App\Http\ListFilters;
use App\Http\Request;
use App\Http\Response;

/**
 * El contrato está en docs/api/producciones.md. No hay un servicio porque solo
 * se lee: no hay reglas que aplicar.
 */
final class PersonController
{
    public function __construct(private readonly PersonRepository $people)
    {
    }

    public function list(Request $request): Response
    {
        $filters = ListFilters::fromQuery(
            ['is_active' => $request->query('is_active')],
            $request->query('page'),
            $request->query('per_page'),
            [],
        );
        $result = $this->people->list($filters);

        return Response::list(
            array_map(self::person(...), $result['people']),
            $filters->page,
            $filters->perPage,
            $result['total'],
        );
    }

    /**
     * Nombra cada campo: uno que se agregue a Person no sale por su cuenta.
     *
     * @return array<string, bool|int|string>
     */
    private static function person(Person $person): array
    {
        return [
            'id' => $person->id,
            'full_name' => $person->fullName,
            'is_active' => $person->isActive,
        ];
    }
}
