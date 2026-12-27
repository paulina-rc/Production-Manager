<?php

// Comprueba cómo son las contraseñas temporales y cuándo vencen.

declare(strict_types=1);

namespace App\Tests\Unit\Auth;

use App\Auth\PasswordRules;
use App\Auth\TemporaryPassword;
use PHPUnit\Framework\TestCase;

final class TemporaryPasswordTest extends TestCase
{
    /**
     * Cerca de 1 de cada 11 sale sin números al primer intento: con tantas, un
     * error al descartarlas se nota siempre.
     */
    private const SAMPLES = 5000;

    public function testEveryPasswordFollowsRules(): void
    {
        foreach (self::samples() as $password) {
            // Letras y números, sin 0, O, 1, l ni I.
            self::assertMatchesRegularExpression('/\A[A-HJ-NP-Za-km-z2-9]{16}\z/', $password);
            self::assertMatchesRegularExpression('/[A-Za-z]/', $password);
            self::assertMatchesRegularExpression('/[2-9]/', $password);
            self::assertNull(PasswordRules::check($password));
        }
    }

    public function testPasswordsDoNotRepeat(): void
    {
        $passwords = self::samples();

        self::assertCount(self::SAMPLES, array_unique($passwords));
    }

    public function testUsesWholeAlphabet(): void
    {
        $used = count_chars(implode('', self::samples()), 3);

        // 24 mayúsculas, 25 minúsculas y 8 números.
        self::assertSame(57, strlen($used));
    }

    public function testExpiresExactly72HoursLaterInUtc(): void
    {
        // 2027-01-15 08:00:00 UTC.
        $expiresAt = TemporaryPassword::expiresAt(1_800_000_000);

        self::assertSame('2027-01-18T08:00:00+00:00', $expiresAt->format(DATE_ATOM));
        self::assertSame(1_800_000_000 + 72 * 60 * 60, $expiresAt->getTimestamp());
    }

    /**
     * @return list<string>
     */
    private static function samples(): array
    {
        return array_map(static fn (): string => TemporaryPassword::generate(), range(1, self::SAMPLES));
    }
}
