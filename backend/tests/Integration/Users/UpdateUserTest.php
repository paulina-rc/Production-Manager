<?php

// Comprueba cómo se lee una cuenta y qué cambia al editarla.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Users;

use App\Auth\Role;
use App\Tests\Support\AuthTables;
use App\Users\UserAccount;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

final class UpdateUserTest extends UserServiceTestCase
{
    private const MISSING_ID = 999;

    public function testFindsAccount(): void
    {
        $id = self::$tables->insertUser([
            'role' => 'admin',
            'is_active' => false,
            'must_change_password' => true,
            'temporary_password_expires_at' => '2027-01-18 08:00:00',
            'last_login_at' => '2027-01-14 14:20:00',
        ]);

        $user = self::service()->find($id);

        // assertEquals compara el contenido: son objetos distintos.
        self::assertEquals(
            new UserAccount(
                $id,
                'Ana Mora',
                AuthTables::EMAIL,
                Role::Admin,
                false,
                true,
                new DateTimeImmutable('2027-01-18T08:00:00Z'),
                new DateTimeImmutable('2027-01-14T14:20:00Z'),
                new DateTimeImmutable(AuthTables::CREATED_AT . 'Z'),
            ),
            $user,
        );
        self::assertOnlyPublicFields($user);
    }

    public function testFindsAccountWithoutOptionalDates(): void
    {
        $user = self::service()->find(self::$tables->insertUser());

        self::assertNull($user->temporaryPasswordExpiresAt);
        self::assertNull($user->lastLoginAt);
    }

    public function testMissingAccountIsNotFound(): void
    {
        self::assertApiError(404, 'not_found', [], static fn () => self::service()->find(self::MISSING_ID));
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $input
     * @param array<string, mixed> $changed Las columnas que deben cambiar.
     */
    #[DataProvider('changes')]
    public function testChangesOnlyWhatIsSent(array $before, array $input, array $changed): void
    {
        $id = self::$tables->insertUser($before);
        $row = self::$tables->user($id);

        $user = self::service()->update($id, $input);

        self::assertSame([...$row, ...$changed, 'updated_at' => self::NOW_TEXT], self::$tables->user($id));
        // Devuelve la cuenta como quedó guardada.
        self::assertEquals(self::service()->find($id), $user);
        self::assertOnlyPublicFields($user);
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>, array<string, mixed>}>
     */
    public static function changes(): array
    {
        return [
            'name' => [[], ['full_name' => ' Ana Rojas '], ['full_name' => 'Ana Rojas']],
            'email' => [[], ['email' => ' Otra@Example.com '], ['email' => 'otra@example.com']],
            'role' => [[], ['role' => 'administration'], ['role' => 'administration']],
            // insertUser() empieza con session_version en 3: solo sube al desactivar
            // una cuenta activa.
            'deactivate' => [[], ['is_active' => false], ['is_active' => 0, 'session_version' => 4]],
            'deactivate inactive' => [['is_active' => false], ['is_active' => false], []],
            'activate' => [['is_active' => false], ['is_active' => true], ['is_active' => 1]],
            'several' => [
                [],
                ['full_name' => 'Ana Rojas', 'role' => 'administration'],
                ['full_name' => 'Ana Rojas', 'role' => 'administration'],
            ],
            // El propio correo no cuenta como repetido.
            'own email' => [[], ['email' => 'ANA@example.com'], []],
            'unknown fields' => [
                [],
                ['full_name' => 'Ana Rojas', 'password_hash' => 'otro', 'session_version' => 9],
                ['full_name' => 'Ana Rojas'],
            ],
        ];
    }

    public function testOtherAccountsStayTheSame(): void
    {
        $id = self::$tables->insertUser();
        $otherId = self::$tables->insertUser(['email' => 'otra@example.com']);
        $other = self::$tables->user($otherId);

        self::service()->update($id, ['full_name' => 'Ana Rojas', 'is_active' => false]);

        self::assertSame($other, self::$tables->user($otherId));
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('nothingToChange')]
    public function testNothingToChangeIsBadRequest(array $input): void
    {
        $id = self::$tables->insertUser();
        $before = self::$tables->user($id);

        self::assertApiError(400, 'bad_request', [], static fn () => self::service()->update($id, $input));
        self::assertSame($before, self::$tables->user($id));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function nothingToChange(): array
    {
        return [
            'empty' => [[]],
            'only unknown fields' => [['password_hash' => 'otro', 'must_change_password' => false]],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, string> $fields
     */
    #[DataProvider('invalidData')]
    public function testInvalidDataChangesNothing(array $input, array $fields): void
    {
        $id = self::$tables->insertUser();
        $before = self::$tables->user($id);

        self::assertApiError(
            422,
            'validation_failed',
            $fields,
            static fn () => self::service()->update($id, $input),
        );
        self::assertSame($before, self::$tables->user($id));
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, string>}>
     */
    public static function invalidData(): array
    {
        $all = [
            'full_name' => 'Escriba el nombre.',
            'email' => 'Escriba el correo.',
            'role' => 'Elija un rol válido.',
            'is_active' => 'Indique si la cuenta está activa.',
        ];

        return [
            'null' => [['full_name' => null, 'email' => null, 'role' => null, 'is_active' => null], $all],
            'empty' => [['full_name' => '', 'email' => '', 'role' => '', 'is_active' => ''], $all],
            'is_active as number' => [['is_active' => 0], ['is_active' => $all['is_active']]],
            'valid name with null role' => [
                ['full_name' => 'Ana Rojas', 'role' => null],
                ['role' => $all['role']],
            ],
        ];
    }

    #[DataProvider('activeStates')]
    public function testEmailOfAnotherAccount(bool $isActive): void
    {
        $id = self::$tables->insertUser();
        self::$tables->insertUser(['email' => 'otra@example.com', 'is_active' => $isActive]);
        $before = self::$tables->user($id);

        self::assertApiError(
            422,
            'validation_failed',
            self::EMAIL_TAKEN,
            static fn () => self::service()->update($id, ['full_name' => 'Ana Rojas', 'email' => 'OTRA@example.com']),
        );
        self::assertSame($before, self::$tables->user($id));
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function activeStates(): array
    {
        return ['active' => [true], 'inactive' => [false]];
    }

    public function testEmailTakenJustBeforeSaving(): void
    {
        $id = self::$tables->insertUser();
        $before = self::$tables->user($id);

        self::assertApiError(
            422,
            'validation_failed',
            self::EMAIL_TAKEN,
            static fn () => self::serviceLosingEmail('otra@example.com')->update($id, ['email' => 'otra@example.com']),
        );
        self::assertSame($before, self::$tables->user($id));
    }

    /**
     * El 404 gana aunque los datos tampoco sirvan.
     *
     * @param array<string, mixed> $input
     */
    #[DataProvider('dataForMissingAccount')]
    public function testMissingAccountGoesBeforeOtherErrors(array $input): void
    {
        self::assertApiError(
            404,
            'not_found',
            [],
            static fn () => self::service()->update(self::MISSING_ID, $input),
        );
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function dataForMissingAccount(): array
    {
        return [
            'valid' => [['full_name' => 'Ana Rojas']],
            'nothing to change' => [[]],
            'invalid' => [['role' => 'otro']],
        ];
    }
}
