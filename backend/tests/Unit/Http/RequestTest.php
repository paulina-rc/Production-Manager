<?php

// Comprueba cómo se lee un pedido y qué cuerpos se rechazan.

declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Http\ApiError;
use App\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RequestTest extends TestCase
{
    private const JSON = ['Content-Type' => 'application/json'];

    public function testMethodIsUppercase(): void
    {
        self::assertSame('PATCH', Request::create('patch', '/api/products')->method());
    }

    public function testPathDropsQueryString(): void
    {
        self::assertSame('/api/products', Request::create('GET', '/api/products?page=2')->path());
    }

    public function testQueryReturnsText(): void
    {
        self::assertSame('2', Request::create('GET', '/api/products', ['page' => '2'])->query('page'));
    }

    public function testQueryIsNullWhenMissingOrNotText(): void
    {
        $request = Request::create('GET', '/api/products', ['page' => ['2']]);

        self::assertNull($request->query('page'));
        self::assertNull($request->query('per_page'));
    }

    public function testHeaderIgnoresCase(): void
    {
        $request = Request::create('GET', '/api/products', headers: ['X-Example' => 'valor']);

        self::assertSame('valor', $request->header('x-EXAMPLE'));
        self::assertNull($request->header('X-Missing'));
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $expected
     */
    #[DataProvider('validBodies')]
    public function testJsonReadsValidBody(string $body, array $headers, array $expected): void
    {
        self::assertSame($expected, Request::create('POST', '/api/products', [], $body, $headers)->json());
    }

    /**
     * @return array<string, array{string, array<string, string>, array<string, mixed>}>
     */
    public static function validBodies(): array
    {
        return [
            'empty body' => ['', [], []],
            'empty object' => ['{}', self::JSON, []],
            'object' => [
                '{"name":"Piña","is_active":true}',
                self::JSON,
                ['name' => 'Piña', 'is_active' => true],
            ],
            'content type with charset' => [
                '{"id":3}',
                ['Content-Type' => 'application/json; charset=utf-8'],
                ['id' => 3],
            ],
        ];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('invalidBodies')]
    public function testJsonRejectsInvalidBody(string $body, array $headers): void
    {
        $error = self::jsonError($body, $headers);

        self::assertSame(400, $error->status());
        self::assertSame('bad_request', $error->errorCode());
    }

    /**
     * @return array<string, array{string, array<string, string>}>
     */
    public static function invalidBodies(): array
    {
        return [
            'malformed' => ['{"name":', self::JSON],
            'list' => ['[1,2]', self::JSON],
            'empty list' => ['[]', self::JSON],
            'null' => ['null', self::JSON],
            'number' => ['5', self::JSON],
            'text' => ['"hola"', self::JSON],
            'other content type' => ['{"id":3}', ['Content-Type' => 'text/plain']],
            'missing content type' => ['{"id":3}', []],
        ];
    }

    #[DataProvider('unreadableJson')]
    public function testJsonErrorDoesNotShowPhpMessage(string $body): void
    {
        $message = self::jsonError($body, self::JSON)->getMessage();

        json_decode($body);
        self::assertNotSame(JSON_ERROR_NONE, json_last_error());
        self::assertStringNotContainsStringIgnoringCase(json_last_error_msg(), $message);
        self::assertSame('El JSON del pedido está mal formado.', $message);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unreadableJson(): array
    {
        return [
            'syntax' => ['{"name":'],
            'invalid utf-8' => ["{\"name\":\"\xB1\"}"],
        ];
    }

    /**
     * @param array<string, string> $headers
     */
    private static function jsonError(string $body, array $headers): ApiError
    {
        try {
            Request::create('POST', '/api/products', [], $body, $headers)->json();
        } catch (ApiError $error) {
            return $error;
        }

        self::fail('Se esperaba un ApiError.');
    }
}
