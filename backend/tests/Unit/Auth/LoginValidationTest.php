<?php

// Comprueba qué datos rechaza el ingreso antes de usar la base.

declare(strict_types=1);

namespace App\Tests\Unit\Auth;

use App\Auth\AccountRepository;
use App\Auth\Login;
use App\Auth\RateLimiter;
use App\Auth\Session;
use App\Http\ApiError;
use App\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LoginValidationTest extends TestCase
{
    private const NO_EMAIL = 'Escriba su correo.';
    private const LONG_EMAIL = 'El correo es muy largo. Use hasta 150 caracteres.';
    private const NO_PASSWORD = 'Escriba su contraseña.';

    /**
     * @param array<string, mixed> $input
     * @param array<string, string> $fields
     */
    #[DataProvider('invalidInputs')]
    public function testRejectsInvalidInputWithoutUsingDatabase(array $input, array $fields): void
    {
        $accounts = $this->createMock(AccountRepository::class);
        $accounts->expects(self::never())->method('findByEmail');
        // Si se revisara el límite, fallaría por la conexión y no con un 422.
        $login = new Login($accounts, new RateLimiter(TestDatabase::unavailable()), new Session());

        try {
            $login->attempt($input, '192.0.2.1');
            self::fail('Se esperaba un ApiError.');
        } catch (ApiError $error) {
            self::assertSame(422, $error->status());
            self::assertSame('validation_failed', $error->errorCode());
            self::assertSame($fields, $error->fields());
        }

        self::assertSame(PHP_SESSION_NONE, session_status());
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, string>}>
     */
    public static function invalidInputs(): array
    {
        $email = 'ana@example.com';
        $password = 'ejemplo2026';

        return [
            // Request::json() devuelve [] si el pedido no trae cuerpo.
            'without body' => [[], ['email' => self::NO_EMAIL, 'password' => self::NO_PASSWORD]],
            'missing email' => [['password' => $password], ['email' => self::NO_EMAIL]],
            'email with only spaces' => [['email' => '  ', 'password' => $password], ['email' => self::NO_EMAIL]],
            'email is not text' => [['email' => [$email], 'password' => $password], ['email' => self::NO_EMAIL]],
            'missing password' => [['email' => $email], ['password' => self::NO_PASSWORD]],
            'empty password' => [['email' => $email, 'password' => ''], ['password' => self::NO_PASSWORD]],
            'password is not text' => [['email' => $email, 'password' => 2026], ['password' => self::NO_PASSWORD]],
            '151 characters' => [
                ['email' => str_repeat('a', 151), 'password' => $password],
                ['email' => self::LONG_EMAIL],
            ],
        ];
    }
}
