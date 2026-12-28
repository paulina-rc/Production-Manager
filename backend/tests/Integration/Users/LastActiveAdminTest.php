<?php

// Comprueba que siempre quede al menos un administrador activo.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php. Los cambios
// simultáneos se prueban en LastActiveAdminConcurrencyTest.php.

declare(strict_types=1);

namespace App\Tests\Integration\Users;

use App\Auth\Role;
use App\Http\ApiError;
use PHPUnit\Framework\Attributes\DataProvider;

final class LastActiveAdminTest extends UserServiceTestCase
{
    private const MISSING_ID = 999;
    private const OTHER_EMAIL = 'otra@example.com';

    /** El cuerpo que muestra docs/api/cuentas.md. */
    private const LAST_ADMIN = [
        'error' => [
            'code' => 'last_admin',
            'message' => 'Debe quedar al menos un administrador activo. '
                . 'Active o nombre a otro antes de hacer este cambio.',
        ],
    ];

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('losingChanges')]
    public function testLastActiveAdminCannotBeLost(array $input): void
    {
        $id = self::insertAdmin();
        // Una cuenta activa con otro rol no cuenta.
        self::$tables->insertUser(['email' => self::OTHER_EMAIL]);

        self::assertLastAdmin($id, $input);
    }

    /**
     * Con dos, el primer cambio se guarda y el mismo cambio al que queda, no.
     *
     * @param array<string, mixed> $input
     */
    #[DataProvider('losingChanges')]
    public function testOneOfTwoActiveAdminsCanBeLost(array $input): void
    {
        $id = self::insertAdmin();
        $lastId = self::insertOtherAdmin();

        $user = self::service()->update($id, $input);

        self::assertFalse($user->isActive && $user->role === Role::Admin);
        self::assertEquals(self::service()->find($id), $user);
        self::assertLastAdmin($lastId, $input);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function losingChanges(): array
    {
        return [
            'deactivate' => [['is_active' => false]],
            'to professor' => [['role' => 'professor']],
            'to administration' => [['role' => 'administration']],
            'deactivate, still admin' => [['role' => 'admin', 'is_active' => false]],
            'other role, still active' => [['role' => 'professor', 'is_active' => true]],
            // El nombre sirve, pero tampoco se guarda si el resto no se puede.
            'with another change' => [['full_name' => 'Ana Rojas', 'is_active' => false]],
        ];
    }

    public function testInactiveAdminDoesNotCount(): void
    {
        $id = self::insertAdmin();
        $inactiveId = self::insertOtherAdmin(['is_active' => false]);

        self::assertLastAdmin($id, ['is_active' => false]);

        // Al reactivar al otro ya quedan dos.
        self::service()->update($inactiveId, ['is_active' => true]);

        self::assertFalse(self::service()->update($id, ['is_active' => false])->isActive);
    }

    public function testAdminWithTemporaryPasswordCounts(): void
    {
        $id = self::insertAdmin();
        $pendingId = self::insertOtherAdmin([
            'must_change_password' => true,
            'temporary_password_expires_at' => '2027-01-18 08:00:00',
        ]);

        self::assertFalse(self::service()->update($id, ['is_active' => false])->isActive);

        // Como cuenta, ahora es el último.
        self::assertLastAdmin($pendingId, ['is_active' => false]);
    }

    /**
     * Solo hay un administrador activo y ninguno de estos cambios lo quita.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $changed Las columnas que deben cambiar.
     */
    #[DataProvider('harmlessChanges')]
    public function testLastActiveAdminAcceptsOtherChanges(array $input, array $changed): void
    {
        $id = self::insertAdmin();

        self::assertChanges($id, $input, $changed);
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function harmlessChanges(): array
    {
        return [
            'name' => [['full_name' => 'Ana Rojas'], ['full_name' => 'Ana Rojas']],
            'email' => [['email' => 'nuevo@example.com'], ['email' => 'nuevo@example.com']],
            'same state' => [['is_active' => true], []],
            'same role' => [['role' => 'admin'], []],
            'same role and state' => [['role' => 'admin', 'is_active' => true], []],
        ];
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $input
     * @param array<string, mixed> $changed Las columnas que deben cambiar.
     */
    #[DataProvider('accountsThatDoNotCount')]
    public function testRuleOnlyProtectsActiveAdmins(array $before, array $input, array $changed): void
    {
        self::insertAdmin();
        $id = self::$tables->insertUser(['email' => self::OTHER_EMAIL, ...$before]);

        self::assertChanges($id, $input, $changed);
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>, array<string, mixed>}>
     */
    public static function accountsThatDoNotCount(): array
    {
        $deactivate = ['is_active' => false];
        // También cierra las sesiones de la cuenta.
        $deactivated = ['is_active' => 0, 'session_version' => 4];
        $inactiveAdmin = ['role' => 'admin', 'is_active' => false];

        return [
            'deactivate professor' => [['role' => 'professor'], $deactivate, $deactivated],
            'deactivate administration' => [['role' => 'administration'], $deactivate, $deactivated],
            'professor to administration' => [
                ['role' => 'professor'],
                ['role' => 'administration'],
                ['role' => 'administration'],
            ],
            'administration to professor' => [
                ['role' => 'administration'],
                ['role' => 'professor'],
                ['role' => 'professor'],
            ],
            'reactivate admin' => [$inactiveAdmin, ['is_active' => true], ['is_active' => 1]],
            'deactivate inactive admin' => [$inactiveAdmin, $deactivate, []],
            'inactive admin to professor' => [$inactiveAdmin, ['role' => 'professor'], ['role' => 'professor']],
        ];
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('losingChanges')]
    public function testMissingAccountGoesBeforeLastAdmin(array $input): void
    {
        self::insertAdmin();

        self::assertApiError(
            404,
            'not_found',
            [],
            static fn () => self::service()->update(self::MISSING_ID, $input),
        );
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, string> $fields
     */
    #[DataProvider('invalidData')]
    public function testInvalidDataGoesBeforeLastAdmin(
        int $status,
        string $code,
        array $input,
        array $fields,
    ): void {
        $id = self::insertAdmin();
        self::$tables->insertUser(['email' => self::OTHER_EMAIL]);
        $before = self::$tables->user($id);

        self::assertApiError($status, $code, $fields, static fn () => self::service()->update($id, $input));
        self::assertSame($before, self::$tables->user($id));
    }

    /**
     * @return array<string, array{int, string, array<string, mixed>, array<string, string>}>
     */
    public static function invalidData(): array
    {
        return [
            'nothing to change' => [400, 'bad_request', [], []],
            'empty name' => [
                422,
                'validation_failed',
                ['full_name' => '', 'is_active' => false],
                ['full_name' => 'Escriba el nombre.'],
            ],
            'invalid role' => [
                422,
                'validation_failed',
                ['role' => 'otro', 'is_active' => false],
                ['role' => 'Elija un rol válido.'],
            ],
            'invalid state' => [
                422,
                'validation_failed',
                ['role' => 'professor', 'is_active' => 'no'],
                ['is_active' => 'Indique si la cuenta está activa.'],
            ],
            'email of another account' => [
                422,
                'validation_failed',
                ['email' => self::OTHER_EMAIL, 'is_active' => false],
                self::EMAIL_TAKEN,
            ],
        ];
    }

    public function testLastActiveAdminCanReceiveTemporaryPassword(): void
    {
        $id = self::insertAdmin();
        // Está inactivo para que la otra cuenta sea la última. El servicio solo
        // compara los ids: si quien pide puede hacerlo lo decide la guardia.
        $actorId = self::insertOtherAdmin(['is_active' => false]);

        $user = self::service()->resetPassword($id, $actorId)->user;

        self::assertTrue($user->isActive);
        self::assertTrue($user->mustChangePassword);
        self::assertSame(Role::Admin, $user->role);
        self::assertLastAdmin($id, ['is_active' => false]);
    }

    public function testLastActiveAdminCannotResetOwnPassword(): void
    {
        $id = self::insertAdmin();
        $before = self::$tables->user($id);

        self::assertApiError(403, 'forbidden', [], static fn () => self::service()->resetPassword($id, $id));
        self::assertSame($before, self::$tables->user($id));
    }

    private static function insertAdmin(): int
    {
        return self::$tables->insertUser(['role' => 'admin']);
    }

    /**
     * @param array<string, bool|int|string|null> $values
     */
    private static function insertOtherAdmin(array $values = []): int
    {
        return self::$tables->insertUser(['email' => 'admin@example.com', 'role' => 'admin', ...$values]);
    }

    /**
     * Revisa la respuesta completa y que no cambie ninguna cuenta.
     *
     * @param array<string, mixed> $input
     */
    private static function assertLastAdmin(int $id, array $input): void
    {
        $before = self::allUsers();

        try {
            self::service()->update($id, $input);
        } catch (ApiError $error) {
            self::assertSame(409, $error->status());
            self::assertSame(self::LAST_ADMIN, $error->toBody());
            self::assertSame($before, self::allUsers());

            return;
        }

        self::fail('Se esperaba el 409 del último administrador.');
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $changed
     */
    private static function assertChanges(int $id, array $input, array $changed): void
    {
        $before = self::$tables->user($id);

        self::service()->update($id, $input);

        self::assertSame([...$before, ...$changed, 'updated_at' => self::NOW_TEXT], self::$tables->user($id));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function allUsers(): array
    {
        return self::$connection->fetchAll('SELECT * FROM users ORDER BY id');
    }
}
