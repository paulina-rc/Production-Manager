<?php

// Comprueba qué cambia al darle a una cuenta otra contraseña temporal.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Users;

use App\Tests\Support\AuthTables;
use PHPUnit\Framework\Attributes\DataProvider;

final class ResetUserPasswordTest extends UserServiceTestCase
{
    /**
     * Una cuenta inactiva también la recibe, pero no se reactiva.
     */
    #[DataProvider('activeStates')]
    public function testReplacesPasswordAndClosesSessions(bool $isActive): void
    {
        $actorId = self::insertActor();
        $id = self::$tables->insertUser(['is_active' => $isActive]);
        $before = self::$tables->user($id);

        $issued = self::service()->resetPassword($id, $actorId);

        $after = self::$tables->user($id);
        self::assertTrue(password_verify($issued->temporaryPassword, $after['password_hash']));
        self::assertFalse(password_verify(AuthTables::PASSWORD, $after['password_hash']));
        self::assertNotNull($after['temporary_password_expires_at']);
        self::assertSame(
            [
                ...$before,
                'password_hash' => $after['password_hash'],
                'must_change_password' => 1,
                'temporary_password_expires_at' => $after['temporary_password_expires_at'],
                'session_version' => 4,
                'updated_at' => self::NOW_TEXT,
            ],
            $after,
        );

        self::assertEquals(self::service()->find($id), $issued->user);
        self::assertSame($isActive, $issued->user->isActive);
        self::assertOnlyPublicFields($issued->user);
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function activeStates(): array
    {
        return ['active' => [true], 'inactive' => [false]];
    }

    public function testOtherAccountsStayTheSame(): void
    {
        $actorId = self::insertActor();
        $id = self::$tables->insertUser();
        $actor = self::$tables->user($actorId);

        self::service()->resetPassword($id, $actorId);

        self::assertSame($actor, self::$tables->user($actorId));
    }

    public function testOwnAccountIsForbidden(): void
    {
        $actorId = self::insertActor();
        $before = self::$tables->user($actorId);

        self::assertApiError(
            403,
            'forbidden',
            [],
            static fn () => self::service()->resetPassword($actorId, $actorId),
        );
        self::assertSame($before, self::$tables->user($actorId));
    }

    public function testMissingAccountIsNotFound(): void
    {
        $actorId = self::insertActor();

        self::assertApiError(
            404,
            'not_found',
            [],
            static fn () => self::service()->resetPassword($actorId + 1, $actorId),
        );
    }

    private static function insertActor(): int
    {
        return self::$tables->insertUser(['email' => 'admin@example.com', 'role' => 'admin']);
    }
}
