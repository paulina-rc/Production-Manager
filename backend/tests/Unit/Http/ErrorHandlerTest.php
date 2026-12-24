<?php

// Comprueba qué ve el cliente cuando algo falla y qué queda en el registro.

declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Http\ApiError;
use App\Http\ErrorHandler;
use App\Http\Response;
use Closure;
use JsonException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;
use TypeError;

final class ErrorHandlerTest extends TestCase
{
    private const SECRET_MESSAGE = "SQLSTATE[23000]: Duplicate entry 'ana@example.com' for key 'email' password=secreto";

    #[DataProvider('expectedErrors')]
    public function testApiErrorIsReturnedWithoutLogging(ApiError $error): void
    {
        $log = [];
        $response = (new ErrorHandler(self::logTo($log)))->respond($error);

        // assertEquals compara el contenido: son dos objetos distintos.
        self::assertEquals(Response::error($error), $response);
        self::assertSame($error->status(), $response->status());
        self::assertSame([], $log);
    }

    /**
     * @return array<string, array{ApiError}>
     */
    public static function expectedErrors(): array
    {
        return [
            'not found' => [ApiError::notFound()],
            'validation with fields' => [ApiError::validationFailed(['name' => 'Escriba el nombre.'])],
        ];
    }

    public function testMethodNotAllowedKeepsAllowHeader(): void
    {
        $log = [];
        $response = (new ErrorHandler(self::logTo($log)))->respond(ApiError::methodNotAllowed(['GET', 'POST']));

        self::assertSame(405, $response->status());
        self::assertSame('GET, POST', $response->headers()['Allow'] ?? null);
        self::assertSame([], $log);
    }

    #[DataProvider('unexpectedErrors')]
    public function testUnexpectedErrorBecomesGeneric500(Throwable $error): void
    {
        $log = [];
        $response = (new ErrorHandler(self::logTo($log)))->respond($error);

        self::assertSame(500, $response->status());
        self::assertSame(
            '{"error":{"code":"internal_error","message":"Ocurrió un error en el servidor. Intente de nuevo."}}',
            $response->body(),
        );
        self::assertCount(1, $log);
    }

    /**
     * @return array<string, array{Throwable}>
     */
    public static function unexpectedErrors(): array
    {
        return [
            'RuntimeException' => [new RuntimeException('Falla.')],
            'LogicException' => [new LogicException('Falla.')],
            'JsonException' => [new JsonException('Falla.')],
            // No es una Exception: PHP lo lanza por su cuenta.
            'TypeError' => [new TypeError('Falla.')],
        ];
    }

    public function testResponseDoesNotRevealOriginalError(): void
    {
        $log = [];
        $error = new RuntimeException(self::SECRET_MESSAGE);
        $response = (new ErrorHandler(self::logTo($log)))->respond($error);
        $sent = $response->body() . print_r($response->headers(), true);

        foreach (['SQLSTATE', 'ana@example.com', 'secreto', 'RuntimeException', basename(__FILE__)] as $detail) {
            self::assertStringNotContainsString($detail, $sent);
        }
    }

    public function testLogKeepsFullDetailInOneEntry(): void
    {
        $log = [];
        $error = new RuntimeException(self::SECRET_MESSAGE);
        (new ErrorHandler(self::logTo($log)))->respond($error);

        self::assertCount(1, $log);
        self::assertStringContainsString(RuntimeException::class, $log[0]);
        self::assertStringContainsString(self::SECRET_MESSAGE, $log[0]);
        self::assertStringContainsString($error->getFile() . ':' . $error->getLine(), $log[0]);
        self::assertStringContainsString($error->getTraceAsString(), $log[0]);
    }

    public function testEachErrorIsLoggedOnce(): void
    {
        $log = [];
        $handler = new ErrorHandler(self::logTo($log));

        $handler->respond(new RuntimeException('Primero.'));
        $handler->respond(ApiError::notFound());
        $handler->respond(new LogicException('Segundo.'));

        self::assertCount(2, $log);
        self::assertStringContainsString('Primero.', $log[0]);
        self::assertStringContainsString('Segundo.', $log[1]);
    }

    /**
     * Registro falso: guarda en el array lo que recibe.
     *
     * @param list<string> $log
     */
    private static function logTo(array &$log): Closure
    {
        return static function (string $line) use (&$log): void {
            $log[] = $line;
        };
    }
}
