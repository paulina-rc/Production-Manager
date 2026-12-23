<?php

// Comprueba que el arranque deja listo lo que toda la API da por hecho.

declare(strict_types=1);

namespace App\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class BootstrapTest extends TestCase
{
    public function testUsesUtcAsTimeZone(): void
    {
        self::assertSame('UTC', date_default_timezone_get());
    }

    public function testMissingClassDoesNotBreakTheAutoloader(): void
    {
        self::assertFalse(class_exists('App\\ClaseQueNoExiste'));
    }
}
