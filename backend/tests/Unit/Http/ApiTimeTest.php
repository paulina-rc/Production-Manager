<?php

// Comprueba el formato de las fechas con hora que responde la API.

declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Http\ApiTime;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ApiTimeTest extends TestCase
{
    #[DataProvider('times')]
    public function testFormat(?string $time, ?string $expected): void
    {
        self::assertSame($expected, ApiTime::format($time === null ? null : new DateTimeImmutable($time)));
    }

    /**
     * @return array<string, array{string|null, string|null}>
     */
    public static function times(): array
    {
        return [
            'UTC' => ['2027-01-15 15:00:00 UTC', '2027-01-15T15:00:00Z'],
            'other zone' => ['2027-01-15 20:30:00 -06:00', '2027-01-16T02:30:00Z'],
            'without date' => [null, null],
        ];
    }
}
