<?php

// Revisa los datos de una cuenta al crearla y al editarla.

declare(strict_types=1);

namespace App\Users;

use App\Auth\Role;
use App\Http\ApiError;

/**
 * Las reglas y los mensajes están en docs/api/cuentas.md. Si el correo ya se usa
 * lo revisa UserService, porque necesita la base.
 */
final class UserInput
{
    /** Lo que cabe en users.full_name y users.email. */
    private const NAME_LENGTH = 100;
    private const EMAIL_LENGTH = 150;

    private const CREATE_FIELDS = ['full_name', 'email', 'role'];
    private const UPDATE_FIELDS = ['full_name', 'email', 'role', 'is_active'];

    /**
     * @param array<string, mixed> $input
     * @return array{full_name: string, email: string, role: string}
     * @throws ApiError 422 si falta un campo o no cumple las reglas.
     */
    public static function forCreate(array $input): array
    {
        return self::validated($input, self::CREATE_FIELDS);
    }

    /**
     * Devuelve solo los campos que llegaron.
     *
     * @param array<string, mixed> $input
     * @return array{full_name?: string, email?: string, role?: string, is_active?: bool}
     * @throws ApiError 400 si no llegó ninguno; 422 si alguno no cumple las
     *     reglas.
     */
    public static function forUpdate(array $input): array
    {
        // Con array_key_exists y no isset: un null es un dato no válido, no un
        // campo que falta.
        $names = array_filter(
            self::UPDATE_FIELDS,
            static fn (string $name): bool => array_key_exists($name, $input),
        );

        if ($names === []) {
            throw ApiError::badRequest('Indique al menos un dato para cambiar.');
        }

        return self::validated($input, $names);
    }

    /**
     * Lo que no está en $names se ignora.
     *
     * @param array<string, mixed> $input
     * @param array<string> $names
     * @return array<string, string|bool>
     */
    private static function validated(array $input, array $names): array
    {
        $values = [];
        $errors = [];

        foreach ($names as $name) {
            $value = self::normalize($name, $input[$name] ?? null);
            $error = self::check($name, $value);

            if ($error === null) {
                $values[$name] = $value;
            } else {
                $errors[$name] = $error;
            }
        }

        if ($errors !== []) {
            throw ApiError::validationFailed($errors);
        }

        return $values;
    }

    /**
     * Un valor de otro tipo queda en null y se trata como si faltara.
     */
    private static function normalize(string $name, mixed $value): string|bool|null
    {
        if ($name === 'is_active') {
            return is_bool($value) ? $value : null;
        }

        if (!is_string($value)) {
            return null;
        }

        return match ($name) {
            'full_name' => trim($value),
            'email' => mb_strtolower(trim($value), 'UTF-8'),
            default => $value,
        };
    }

    private static function check(string $name, string|bool|null $value): ?string
    {
        return match ($name) {
            'full_name' => self::checkName((string) $value),
            'email' => self::checkEmail((string) $value),
            'role' => Role::tryFrom((string) $value) === null ? 'Elija un rol válido.' : null,
            'is_active' => $value === null ? 'Indique si la cuenta está activa.' : null,
        };
    }

    private static function checkName(string $name): ?string
    {
        return match (true) {
            $name === '' => 'Escriba el nombre.',
            mb_strlen($name, 'UTF-8') > self::NAME_LENGTH => 'El nombre es muy largo. Use hasta 100 caracteres.',
            default => null,
        };
    }

    private static function checkEmail(string $email): ?string
    {
        return match (true) {
            $email === '' => 'Escriba el correo.',
            mb_strlen($email, 'UTF-8') > self::EMAIL_LENGTH => 'El correo es muy largo. Use hasta 150 caracteres.',
            filter_var($email, FILTER_VALIDATE_EMAIL) === false => 'El correo no es válido.',
            default => null,
        };
    }
}
