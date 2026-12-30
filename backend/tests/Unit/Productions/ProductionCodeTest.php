<?php

// Comprueba cómo se arma el código de una producción.

declare(strict_types=1);

namespace App\Tests\Unit\Productions;

use App\Productions\ProductionCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProductionCodeTest extends TestCase
{
    #[DataProvider('codes')]
    public function testFromId(int $id, string $code): void
    {
        self::assertSame($code, ProductionCode::fromId($id));
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function codes(): array
    {
        return [
            'one digit' => [7, 'PM-0007'],
            'four digits' => [1171, 'PM-1171'],
            'last with four digits' => [9999, 'PM-9999'],
            'five digits' => [12345, 'PM-12345'],
        ];
    }
}
