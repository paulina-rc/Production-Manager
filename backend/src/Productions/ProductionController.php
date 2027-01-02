<?php

// Rutas de las producciones: pasan el pedido al servicio y arman la respuesta.

declare(strict_types=1);

namespace App\Productions;

use App\Auth\User;
use App\Http\ApiTime;
use App\Http\Request;
use App\Http\Response;

/**
 * El contrato está en docs/api/producciones.md y las reglas, en
 * ProductionService.
 */
final class ProductionController
{
    public function __construct(private readonly ProductionService $productions)
    {
    }

    /**
     * @param array<string, string> $params
     */
    public function list(Request $request, array $params, User $user): Response
    {
        $result = $this->productions->list(
            [
                'date_from' => $request->query('date_from'),
                'date_to' => $request->query('date_to'),
                'product_id' => $request->query('product_id'),
                'section_id' => $request->query('section_id'),
                'status' => $request->query('status'),
                'person_id' => $request->query('person_id'),
            ],
            $request->query('page'),
            $request->query('per_page'),
        );

        return Response::list(
            array_map(
                static fn (Production $production): array => self::production($production, $user),
                $result['productions'],
            ),
            $result['page'],
            $result['per_page'],
            $result['total'],
        );
    }

    /**
     * @param array<string, string> $params
     */
    public function create(Request $request, array $params, User $user): Response
    {
        return Response::created(self::production($this->productions->create($request->json(), $user), $user));
    }

    /**
     * @param array<string, string> $params
     */
    public function show(Request $request, array $params, User $user): Response
    {
        return Response::data(self::production($this->productions->find((int) $params['id']), $user));
    }

    /**
     * @param array<string, string> $params
     */
    public function update(Request $request, array $params, User $user): Response
    {
        // Va antes de leer el cuerpo: si la producción no existe, no la puede
        // editar o está anulada, la respuesta es 404, 403 o 409 aunque el JSON
        // esté mal formado.
        $id = $this->productions->findEditable((int) $params['id'], $user)->id;

        return Response::data(self::production($this->productions->update($id, $request->json(), $user), $user));
    }

    /**
     * @param array<string, string> $params
     */
    public function void(Request $request, array $params, User $user): Response
    {
        // Va antes de leer el cuerpo, igual que en update().
        $id = $this->productions->findEditable((int) $params['id'], $user)->id;

        return Response::data(self::production($this->productions->void($id, $request->json(), $user), $user));
    }

    /**
     * @param array<string, string> $params
     */
    public function history(Request $request, array $params): Response
    {
        $result = $this->productions->history(
            (int) $params['id'],
            $request->query('page'),
            $request->query('per_page'),
        );

        return Response::list(
            array_map(self::change(...), $result['changes']),
            $result['page'],
            $result['per_page'],
            $result['total'],
        );
    }

    /**
     * Nombra cada campo: uno que se agregue a Production no sale por su cuenta.
     *
     * @param User $user Quien pregunta: de esa persona depende can_edit.
     * @return array<string, array<string, bool|int|string>|bool|int|string|null>
     */
    private static function production(Production $production, User $user): array
    {
        return [
            'id' => $production->id,
            'code' => $production->code,
            'production_date' => $production->productionDate,
            'product' => [
                'id' => $production->product['id'],
                'name' => $production->product['name'],
            ],
            'section' => [
                'id' => $production->section['id'],
                'name' => $production->section['name'],
                'school_year' => $production->section['school_year'],
            ],
            'quantity' => $production->quantity,
            'unit' => [
                'id' => $production->unit['id'],
                'name' => $production->unit['name'],
                'symbol' => $production->unit['symbol'],
                'allows_decimals' => $production->unit['allows_decimals'],
            ],
            'raw_materials' => $production->rawMaterials,
            'registered_by' => self::person($production->registeredBy),
            'processed_by' => self::person($production->processedBy),
            'status' => $production->status,
            'voided_at' => ApiTime::format($production->voidedAt),
            'voided_by' => $production->voidedBy === null ? null : self::person($production->voidedBy),
            'void_reason' => $production->voidReason,
            // La anulación es definitiva: ni Admin la puede cambiar.
            'can_edit' => !$production->isVoided()
                && ProductionPolicy::canEdit($user, $production->registeredBy['id']),
            'created_at' => ApiTime::format($production->createdAt),
            'updated_at' => ApiTime::format($production->updatedAt),
        ];
    }

    /**
     * Nombra cada campo, igual que production().
     *
     * @return array<string, array<mixed>|int|string|null>
     */
    private static function change(Change $change): array
    {
        return [
            'id' => $change->id,
            'action' => $change->action,
            'user' => [
                'id' => $change->user['id'],
                'full_name' => $change->user['full_name'],
                'role' => $change->user['role'],
            ],
            'changes' => $change->changes,
            'reason' => $change->reason,
            'created_at' => ApiTime::format($change->createdAt),
        ];
    }

    /**
     * @param array{id: int, full_name: string} $person
     * @return array{id: int, full_name: string}
     */
    private static function person(array $person): array
    {
        return ['id' => $person['id'], 'full_name' => $person['full_name']];
    }
}
