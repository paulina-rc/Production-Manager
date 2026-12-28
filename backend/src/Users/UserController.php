<?php

// Rutas de las cuentas: pasan el pedido al servicio y arman la respuesta.

declare(strict_types=1);

namespace App\Users;

use App\Auth\User;
use App\Http\Request;
use App\Http\Response;
use DateTimeImmutable;

/**
 * El contrato está en docs/api/cuentas.md y las reglas, en UserService.
 */
final class UserController
{
    public function __construct(private readonly UserService $users)
    {
    }

    public function list(Request $request): Response
    {
        $result = $this->users->list(
            [
                'role' => $request->query('role'),
                'is_active' => $request->query('is_active'),
                'q' => $request->query('q'),
            ],
            $request->query('page'),
            $request->query('per_page'),
        );

        return Response::list(
            array_map(self::account(...), $result['users']),
            $result['page'],
            $result['per_page'],
            $result['total'],
        );
    }

    public function create(Request $request): Response
    {
        $issued = $this->users->create($request->json());

        return Response::created([
            ...self::account($issued->user),
            'temporary_password' => $issued->temporaryPassword,
        ]);
    }

    /**
     * @param array<string, string> $params
     */
    public function show(Request $request, array $params): Response
    {
        return Response::data(self::account($this->users->find((int) $params['id'])));
    }

    /**
     * @param array<string, string> $params
     */
    public function update(Request $request, array $params): Response
    {
        // Se busca antes de leer el cuerpo: si la cuenta no existe, la respuesta
        // es 404 aunque el JSON esté mal formado.
        $id = $this->users->find((int) $params['id'])->id;

        return Response::data(self::account($this->users->update($id, $request->json())));
    }

    /**
     * @param array<string, string> $params
     */
    public function resetPassword(Request $request, array $params, User $actor): Response
    {
        $issued = $this->users->resetPassword((int) $params['id'], $actor->id);

        return Response::data([
            'temporary_password' => $issued->temporaryPassword,
            'temporary_password_expires_at' => self::time($issued->user->temporaryPasswordExpiresAt),
        ]);
    }

    /**
     * Nombra cada campo: uno que se agregue a UserAccount no sale por su cuenta.
     *
     * @return array<string, bool|int|string|null>
     */
    private static function account(UserAccount $user): array
    {
        return [
            'id' => $user->id,
            'full_name' => $user->fullName,
            'email' => $user->email,
            'role' => $user->role->value,
            'is_active' => $user->isActive,
            'must_change_password' => $user->mustChangePassword,
            'temporary_password_expires_at' => self::time($user->temporaryPasswordExpiresAt),
            'last_login_at' => self::time($user->lastLoginAt),
            'created_at' => self::time($user->createdAt),
        ];
    }

    /**
     * Las horas de UserAccount ya van en UTC: por eso la Z es fija.
     */
    private static function time(?DateTimeImmutable $time): ?string
    {
        return $time?->format('Y-m-d\TH:i:s\Z');
    }
}
