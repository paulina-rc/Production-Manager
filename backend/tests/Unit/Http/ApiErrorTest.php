<?php

// Comprueba que cada error sale con el estado, el código y el cuerpo del contrato.

declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Http\ApiError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class ApiErrorTest extends TestCase
{
    #[DataProvider('baseErrors')]
    public function testBaseErrorHasContractStatusAndCode(ApiError $error, int $status, string $code): void
    {
        self::assertSame($status, $error->status());
        self::assertSame($code, $error->errorCode());
    }

    /**
     * @return array<string, array{ApiError, int, string}>
     */
    public static function baseErrors(): array
    {
        return [
            'badRequest' => [ApiError::badRequest(), 400, 'bad_request'],
            'unauthenticated' => [ApiError::unauthenticated(), 401, 'unauthenticated'],
            'forbidden' => [ApiError::forbidden(), 403, 'forbidden'],
            'notFound' => [ApiError::notFound(), 404, 'not_found'],
            'methodNotAllowed' => [ApiError::methodNotAllowed(['GET']), 405, 'method_not_allowed'],
            'conflict' => [ApiError::conflict(), 409, 'conflict'],
            'validationFailed' => [ApiError::validationFailed(['name' => 'Falta.']), 422, 'validation_failed'],
            'tooManyRequests' => [ApiError::tooManyRequests(540), 429, 'too_many_requests'],
            'internal' => [ApiError::internal(), 500, 'internal_error'],
        ];
    }

    public function testMethodNotAllowedListsMethodsInAllowHeader(): void
    {
        self::assertSame(['Allow' => 'GET, POST'], ApiError::methodNotAllowed(['GET', 'POST'])->headers());
    }

    public function testTooManyRequestsSendsWaitInRetryAfterHeader(): void
    {
        self::assertSame(['Retry-After' => '540'], ApiError::tooManyRequests(540)->headers());
    }

    public function testRetryAfterDoesNotChangeBody(): void
    {
        self::assertSame(
            ['error' => [
                'code' => 'too_many_requests',
                'message' => 'Hubo demasiados intentos. Espere un momento e intente de nuevo.',
            ]],
            ApiError::tooManyRequests(540)->toBody(),
        );
    }

    public function testOtherErrorsHaveNoExtraHeaders(): void
    {
        $withHeaders = ['methodNotAllowed' => true, 'tooManyRequests' => true];

        foreach (array_diff_key(self::baseErrors(), $withHeaders) as $name => [$error]) {
            self::assertSame([], $error->headers(), $name);
        }

        self::assertSame([], ApiError::custom(403, 'module_code', 'Mensaje.')->headers());
    }

    public function testBodyOmitsEmptyFields(): void
    {
        self::assertSame(
            ['error' => ['code' => 'not_found', 'message' => 'No existe.']],
            ApiError::notFound('No existe.')->toBody(),
        );
    }

    public function testBodyIncludesFields(): void
    {
        $fields = ['quantity' => 'Esta unidad no acepta decimales.'];

        self::assertSame(
            ['error' => [
                'code' => 'validation_failed',
                'message' => 'Revise los campos marcados.',
                'fields' => $fields,
            ]],
            ApiError::validationFailed($fields)->toBody(),
        );
    }

    // Si aceptara un argumento, el detalle del error original podría llegar al cliente.
    public function testInternalTakesNoArgumentsAndUsesContractMessage(): void
    {
        self::assertSame(0, (new ReflectionMethod(ApiError::class, 'internal'))->getNumberOfParameters());
        self::assertSame('Ocurrió un error en el servidor. Intente de nuevo.', ApiError::internal()->getMessage());
    }

    public function testCustomKeepsItsValues(): void
    {
        $error = ApiError::custom(422, 'module_code', 'Mensaje.', ['reason' => 'Escriba el motivo.']);

        self::assertSame(422, $error->status());
        self::assertSame('module_code', $error->errorCode());
        self::assertSame('Mensaje.', $error->getMessage());
        self::assertSame(['reason' => 'Escriba el motivo.'], $error->fields());
    }
}
