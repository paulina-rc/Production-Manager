<?php

// Comprueba que las respuestas salen con la forma del contrato, sin enviarlas.

declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Http\ApiError;
use App\Http\Response;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ResponseTest extends TestCase
{
    public function testDataWrapsResult(): void
    {
        $response = Response::data(['id' => 3]);

        self::assertSame(200, $response->status());
        self::assertSame('{"data":{"id":3}}', $response->body());
    }

    public function testDataAcceptsAnotherStatus(): void
    {
        self::assertSame(201, Response::data(['id' => 3], 201)->status());
    }

    public function testCreatedUsesStatus201(): void
    {
        $response = Response::created(['id' => 3]);

        self::assertSame(201, $response->status());
        self::assertSame('{"data":{"id":3}}', $response->body());
    }

    /**
     * @param array<mixed> $items
     */
    #[DataProvider('lists')]
    public function testListIncludesItemsAndMeta(array $items, int $total, string $body): void
    {
        $response = Response::list($items, 1, 50, $total);

        self::assertSame(200, $response->status());
        self::assertSame($body, $response->body());
    }

    /**
     * @return array<string, array{array<mixed>, int, string}>
     */
    public static function lists(): array
    {
        return [
            'items' => [
                [['id' => 3], ['id' => 4]],
                120,
                '{"data":[{"id":3},{"id":4}],"meta":{"page":1,"per_page":50,"total":120}}',
            ],
            'keys with gaps' => [
                [2 => ['id' => 3], 5 => ['id' => 4]],
                2,
                '{"data":[{"id":3},{"id":4}],"meta":{"page":1,"per_page":50,"total":2}}',
            ],
            'empty' => [[], 0, '{"data":[],"meta":{"page":1,"per_page":50,"total":0}}'],
        ];
    }

    public function testNoContentHasNoBodyOrContentType(): void
    {
        $response = Response::noContent();

        self::assertSame(204, $response->status());
        self::assertSame('', $response->body());
        self::assertArrayNotHasKey('Content-Type', $response->headers());
    }

    #[DataProvider('responsesWithBody')]
    public function testResponseWithBodyIsPrivateJson(Response $response): void
    {
        self::assertSame('application/json; charset=utf-8', $response->headers()['Content-Type'] ?? null);
        self::assertSame('no-store', $response->headers()['Cache-Control'] ?? null);
    }

    /**
     * @return array<string, array{Response}>
     */
    public static function responsesWithBody(): array
    {
        return [
            'data' => [Response::data(null)],
            'created' => [Response::created(['id' => 3])],
            'list' => [Response::list([], 1, 50, 0)],
            'error' => [Response::error(ApiError::notFound())],
            'error with own headers' => [Response::error(ApiError::methodNotAllowed(['GET']))],
        ];
    }

    public function testErrorIncludesFields(): void
    {
        $response = Response::error(ApiError::validationFailed(['quantity' => 'Esta unidad no acepta decimales.']));

        self::assertSame(422, $response->status());
        self::assertSame(
            '{"error":{"code":"validation_failed","message":"Revise los campos marcados.",'
            . '"fields":{"quantity":"Esta unidad no acepta decimales."}}}',
            $response->body(),
        );
    }

    public function testErrorKeepsAllowHeader(): void
    {
        $response = Response::error(ApiError::methodNotAllowed(['GET', 'POST']));

        self::assertSame(405, $response->status());
        self::assertSame('GET, POST', $response->headers()['Allow'] ?? null);
    }

    public function testBodyKeepsAccentsAndSlashesReadable(): void
    {
        self::assertSame('{"data":"Piña y maíz 1/2"}', Response::data('Piña y maíz 1/2')->body());
    }

    public function testInvalidUtf8Throws(): void
    {
        $this->expectException(JsonException::class);

        Response::data("\xB1");
    }
}
