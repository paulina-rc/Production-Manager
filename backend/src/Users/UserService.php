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
     *     algún dato no sirve o el correo es de otra cuenta.
     */
    public function update(int $id, array $input): UserAccount
    {
        return self::savingEmail(fn (): UserAccount => $this->connection->transaction(
            function () use ($id, $input): UserAccount {
                // Primero el 404, aunque los datos tampoco sirvan.
                $this->find($id);
                $changes = UserInput::forUpdate($input);

                if (isset($changes['email'])) {
                    $this->checkEmail($changes['email'], $id);
                }

                // Lo que dependa del estado de las demás cuentas (409) se revisa
                // aquí: con los datos ya válidos y en la misma transacción que
                // guarda.
                $this->users->update($id, $changes, ($this->clock)());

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
