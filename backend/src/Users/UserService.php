<?php

// Administración de cuentas: listar, crear, editar y dar contraseñas temporales.

declare(strict_types=1);

namespace App\Users;

use App\Auth\PasswordHasher;
use App\Auth\Role;
use App\Auth\TemporaryPassword;
use App\Database\Connection;
use App\Http\ApiError;
use Closure;
use PDOException;

/**
 * Las reglas están en docs/api/cuentas.md. No revisa el rol de quien hace el
 * pedido: eso le toca a la guardia, antes de llegar aquí.
 */
final class UserService
{
    /** Código de MySQL y MariaDB para un valor repetido en un índice único. */
    private const DUPLICATE_KEY = 1062;

    private readonly UserRepository $users;

    /** @var Closure(): int */
    private readonly Closure $clock;

    /**
     * @param (Closure(): int)|null $clock Hora actual en segundos. Se puede
     *     cambiar para que las pruebas no tengan que esperar.
     */
    public function __construct(private readonly Connection $connection, ?Closure $clock = null)
    {
        $this->users = new UserRepository($connection);
        $this->clock = $clock ?? time(...);
    }

    /**
     * Recibe los textos como vienen en la dirección, para responder juntos los
     * errores de los filtros y los de la página.
     *
     * @param array<string, string|null> $filters role, is_active y q.
     * @return array{users: list<UserAccount>, page: int, per_page: int, total: int}
     * @throws ApiError 422 si algún valor no sirve.
     */
    public function list(array $filters = [], ?string $page = null, ?string $perPage = null): array
    {
        $valid = UserFilters::fromQuery($filters, $page, $perPage);

        return [...$this->users->list($valid), 'page' => $valid->page, 'per_page' => $valid->perPage];
    }

    /**
     * @throws ApiError 404 si no existe.
     */
    public function find(int $id): UserAccount
    {
        return $this->users->find($id) ?? throw ApiError::notFound();
    }

    /**
     * @param array<string, mixed> $input full_name, email y role.
     * @return IssuedPassword La cuenta y su contraseña temporal, que no se puede
     *     volver a consultar.
     * @throws ApiError 422 si algún dato no sirve o el correo ya se usa.
     */
    public function create(array $input): IssuedPassword
    {
        $data = UserInput::forCreate($input);
        $this->checkEmail($data['email']);

        $password = TemporaryPassword::generate();
        $hash = PasswordHasher::hash($password);
        $now = ($this->clock)();

        $id = self::savingEmail(fn (): int => $this->users->create(
            $data['full_name'],
            $data['email'],
            Role::from($data['role']),
            $hash,
            TemporaryPassword::expiresAt($now),
            $now,
        ));

        return new IssuedPassword($this->find($id), $password);
    }

    /**
     * @param array<string, mixed> $input full_name, email, role e is_active; al
     *     menos uno.
     * @return UserAccount La cuenta ya cambiada.
     * @throws ApiError 404 si no existe; 400 si no hay nada que cambiar; 422 si
     *     algún dato no sirve o el correo es de otra cuenta; 409 si no quedaría
     *     un administrador activo.
     */
    public function update(int $id, array $input): UserAccount
    {
        return self::savingEmail(fn (): UserAccount => $this->connection->transaction(
            function () use ($id, $input): UserAccount {
                // Las cuentas se leen con bloqueo, y antes que cualquier otra
                // consulta. Una lectura normal no espera a los demás pedidos y,
                // en InnoDB, fija la versión de los datos que verán las
                // siguientes: dos administradores que se desactivan a la vez se
                // verían activos entre sí y se guardarían los dos cambios.
                //
                // Los demás administradores solo importan si llega el rol o el
                // estado. Al corregir un nombre no hace falta frenar a nadie.
                $locked = isset($input['role']) || isset($input['is_active'])
                    ? $this->users->lockWithActiveAdmins($id)
                    : $this->users->lock($id);

                // Primero el 404, aunque los datos tampoco sirvan.
                $user = $locked[$id] ?? throw ApiError::notFound();
                $changes = UserInput::forUpdate($input);

                if (isset($changes['email'])) {
                    $this->checkEmail($changes['email'], $id);
                }

                if (self::losesActiveAdmin($user, $changes) && count($locked) === 1) {
                    // Solo se bloqueó esta cuenta: no hay otro administrador
                    // activo.
                    throw self::lastAdmin();
                }

                // La guardia solo cierra una sesión cuando llega un pedido con la
                // cuenta inactiva. Sin esto, si se reactiva antes de ese pedido,
                // la sesión de antes volvería a servir.
                $isDeactivated = $user->isActive && ($changes['is_active'] ?? true) === false;
                $this->users->update($id, $changes, $isDeactivated, ($this->clock)());

                return $this->find($id);
            },
        ));
    }

    /**
     * Cierra las sesiones de la cuenta. Si está inactiva, sigue inactiva.
     *
     * @param int $actorId El administrador que hace el pedido.
     * @throws ApiError 403 si la cuenta es la suya; 404 si no existe.
     */
    public function resetPassword(int $id, int $actorId): IssuedPassword
    {
        // La propia se cambia desde el perfil, que pide la actual: si no, una
        // sesión olvidada abierta bastaría para quedarse con la cuenta.
        if ($id === $actorId) {
            throw ApiError::forbidden(
                'No puede generar una contraseña temporal para su propia cuenta. Cámbiela desde su perfil.',
            );
        }

        $this->find($id);

        $password = TemporaryPassword::generate();
        $hash = PasswordHasher::hash($password);
        $now = ($this->clock)();
        $this->users->setTemporaryPassword($id, $hash, TemporaryPassword::expiresAt($now), $now);

        return new IssuedPassword($this->find($id), $password);
    }

    /**
     * Dice si la cuenta es hoy un administrador activo y con el cambio deja de
     * serlo. Cuenta también si tiene pendiente cambiar la contraseña temporal.
     *
     * @param array{role?: string, is_active?: bool, ...} $changes
     */
    private static function losesActiveAdmin(UserAccount $user, array $changes): bool
    {
        $isActiveAdmin = $user->isActive && $user->role === Role::Admin;
        $staysActiveAdmin = ($changes['is_active'] ?? true)
            && ($changes['role'] ?? Role::Admin->value) === Role::Admin->value;

        return $isActiveAdmin && !$staysActiveAdmin;
    }

    private static function lastAdmin(): ApiError
    {
        return ApiError::custom(
            409,
            'last_admin',
            'Debe quedar al menos un administrador activo. Active o nombre a otro antes de hacer este cambio.',
        );
    }

    private function checkEmail(string $email, ?int $exceptId = null): void
    {
        if ($this->users->emailExists($email, $exceptId)) {
            throw self::emailTaken();
        }
    }

    /**
     * Entre checkEmail() y el guardado, otro pedido puede tomar el mismo correo.
     * Ahí decide el índice único, y la persona recibe el mismo error.
     *
     * El correo es el único dato de users que no se puede repetir, aparte del
     * id, que lo asigna la base.
     *
     * @template T
     * @param callable(): T $save
     * @return T
     */
    private static function savingEmail(callable $save): mixed
    {
        try {
            return $save();
        } catch (PDOException $error) {
            throw ($error->errorInfo[1] ?? null) === self::DUPLICATE_KEY ? self::emailTaken() : $error;
        }
    }

    private static function emailTaken(): ApiError
    {
        return ApiError::validationFailed(['email' => 'Ya hay una cuenta con ese correo.']);
    }
}
