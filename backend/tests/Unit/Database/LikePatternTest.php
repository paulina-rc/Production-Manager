<?php

// Comprueba el patrón para buscar un texto con LIKE.

declare(strict_types=1);

namespace App\Tests\Unit\Database;

use App\Database\LikePattern;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LikePatternTest extends TestCase
{
    #[DataProvider('texts')]
    public function testContains(string $text, string $expected): void
    {
        self::assertSame($expected, LikePattern::contains($text));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function texts(): array
    {
        return [
            'plain' => ['piña', '%piña%'],
            'percent' => ['100%', '%100!%%'],
            'underscore' => ['a_b', '%a!_b%'],
            'exclamation mark' => ['a!b', '%a!!b%'],
            // El ! que se agrega no se debe escapar otra vez.
            'all together' => ['!%_', '%!!!%!_%'],
        ];
    }
}
