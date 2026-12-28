<?php

// Comprueba qué se guarda al crear una cuenta y qué datos se rechazan.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

declare(strict_types=1);

namespace App\Tests\Integration\Users;

use App\Auth\Role;
use App\Tests\Support\AuthTables;
use PHPUnit\Framework\Attributes\DataProvider;

final class CreateUserTest extends UserServiceTestCase
{
    private const INPUT = ['full_name' => 'Ana Mora', 'email' => AuthTables::EMAIL, 'role' => 'administration'];

    public function testSavesNewAccount(): void
    {
        $issued = self::service()->create([
            'full_name' => '  Ana Mora Ñurinda ',
            'email' => ' ANA@Example.COM ',
            'role' => 'administration',
        ]);

        $row = self::$tables->user($issued->user->id);
        self::assertSame('Ana Mora Ñurinda', $row['full_name']);
        self::assertSame('ana@example.com', $row['email']);
        self::assertSame('administration', $row['role']);
        self::assertSame(1, $row['is_active']);
        self::assertSame(1, $row['must_change_password']);
        self::assertSame(1, $row['session_version']);
        self::assertNull($row['last_login_at']);
        self::assertSame(self::NOW_TEXT, $row['created_at']);
        self::assertSame(self::NOW_TEXT, $row['updated_at']);
    }

    public function testReturnsSavedAccountAndWorkingPassword(): void
    {
        $issued = self::service()->create(self::INPUT);
        $user = $issued->user;

        self::assertSame('Ana Mora', $user->fullName);
        self::assertSame(AuthTables::EMAIL, $user->email);
        self::assertSame(Role::Administration, $user->role);
        self::assertTrue($user->isActive);
        self::assertTrue($user->mustChangePassword);
        self::assertNull($user->lastLoginAt);
        self::assertSame(self::NOW, $user->createdAt->getTimestamp());

        $hash = self::$tables->user($user->id)['password_hash'];
        self::assertTrue(password_verify($issued->temporaryPassword, $hash));
    }

    public function testReturnsOnlyPublicFields(): void
    {
        $issued = self::service()->create(self::INPUT);

        self::assertSame(['user', 'temporaryPassword'], array_keys(get_object_vars($issued)));
        self::assertOnlyPublicFields($issued->user);
    }

    public function testIgnoresOtherFields(): void
    {
        $issued = self::service()->create([
            ...self::INPUT,
            'is_active' => false,
            'must_change_password' => false,
            'password_hash' => 'otro',
            'session_version' => 9,
        ]);

        $row = self::$tables->user($issued->user->id);
        self::assertSame(1, $row['is_active']);
        self::assertSame(1, $row['must_change_password']);
        self::assertSame(1, $row['session_version']);
        self::assertTrue(password_verify($issued->temporaryPassword, $row['password_hash']));
    }

    #[DataProvider('repeatedEmails')]
    public function testRepeatedEmail(string $saved, bool $isActive, string $email): void
    {
        self::$tables->insertUser(['email' => $saved, 'is_active' => $isActive]);

        self::assertApiError(
            422,
            'validation_failed',
            self::EMAIL_TAKEN,
            static fn () => self::service()->create([...self::INPUT, 'email' => $email]),
        );
        self::assertSame(1, self::countUsers());
    }

    /**
     * @return array<string, array{string, bool, string}> El guardado, si su
     *     cuenta está activa y el que llega.
     */
    public static function repeatedEmails(): array
    {
        return [
            'active' => ['ana@example.com', true, 'ana@example.com'],
            'inactive' => ['ana@example.com', false, 'ana@example.com'],
            'other case' => ['ana@example.com', true, 'ANA@Example.com'],
            // La tilde va en el guardado porque un correo que llega con tilde se
            // rechaza antes, por no ser válido.
            'other accents' => ['aná@example.com', true, 'ana@example.com'],
        ];
    }

    public function testEmailTakenJustBeforeSaving(): void
    {
        self::assertApiError(
            422,
            'validation_failed',
            self::EMAIL_TAKEN,
            static fn () => self::serviceLosingEmail(AuthTables::EMAIL)->create(self::INPUT),
        );
        // Solo quedó la del otro pedido.
        self::assertSame(1, self::countUsers());
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, string> $fields
     */
    #[DataProvider('invalidData')]
    public function testInvalidData(array $input, array $fields): void
    {
        self::assertApiError(422, 'validation_failed', $fields, static fn () => self::service()->create($input));
        self::assertSame(0, self::countUsers());
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, string>}>
     */
    public static function invalidData(): array
    {
        $noName = ['full_name' => 'Escriba el nombre.'];
        $noEmail = ['email' => 'Escriba el correo.'];
        $badEmail = ['email' => 'El correo no es válido.'];
        $badRole = ['role' => 'Elija un rol válido.'];

        return [
            'without data' => [[], [...$noName, ...$noEmail, ...$badRole]],
            'only spaces' => [
                ['full_name' => ' ', 'email' => ' ', 'role' => ' '],
                [...$noName, ...$noEmail, ...$badRole],
            ],
            'not text' => [
                ['full_name' => ['Ana'], 'email' => 5, 'role' => true],
                [...$noName, ...$noEmail, ...$badRole],
            ],
            'missing name and unknown role' => [
                ['email' => AuthTables::EMAIL, 'role' => 'otro'],
                [...$noName, ...$badRole],
            ],
            'malformed email' => [[...self::INPUT, 'email' => 'ana'], $badEmail],
            'email with accent' => [[...self::INPUT, 'email' => 'aná@example.com'], $badEmail],
            'too long' => [
                [
                    'full_name' => str_repeat('ñ', 101),
                    'email' => str_repeat('a', 139) . '@example.com',
                    'role' => 'admin',
                ],
                [
                    'full_name' => 'El nombre es muy largo. Use hasta 100 caracteres.',
                    'email' => 'El correo es muy largo. Use hasta 150 caracteres.',
                ],
            ],
        ];
    }

    public function testLongestNameFits(): void
    {
        // En caracteres y no en bytes: la ñ ocupa dos.
        $name = str_repeat('ñ', 100);

        $issued = self::service()->create([...self::INPUT, 'full_name' => $name]);

        self::assertSame($name, self::$tables->user($issued->user->id)['full_name']);
    }
}
