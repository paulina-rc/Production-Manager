<?php

// Comprueba de dónde sale la IP de un pedido.

declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Http\Request;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\TestCase;

/**
 * Cambia $_SERVER; BackupGlobals lo deja como estaba después de cada prueba.
 */
#[BackupGlobals(true)]
final class RequestIpTest extends TestCase
{
    public function testIpComesFromRemoteAddr(): void
    {
        $_SERVER['REMOTE_ADDR'] = '192.0.2.1';

        self::assertSame('192.0.2.1', Request::fromGlobals()->ip());
    }

    public function testMissingRemoteAddrUsesFixedIp(): void
    {
        unset($_SERVER['REMOTE_ADDR']);

        self::assertSame('0.0.0.0', Request::fromGlobals()->ip());
        self::assertSame('0.0.0.0', Request::create('GET', '/api/session')->ip());
    }

    public function testForwardedForIsIgnored(): void
    {
        // Lo escribe el cliente: si contara, podría saltarse el límite.
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.7';
        $_SERVER['REMOTE_ADDR'] = '192.0.2.1';
        self::assertSame('192.0.2.1', Request::fromGlobals()->ip());

        unset($_SERVER['REMOTE_ADDR']);
        self::assertSame('0.0.0.0', Request::fromGlobals()->ip());
    }
}
