<?php

// Comprueba el hash de las contraseñas y el hash falso.

declare(strict_types=1);

namespace App\Tests\Unit\Auth;

use App\Auth\PasswordHasher;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;

final class PasswordHasherTest extends TestCase
{
    private const PASSWORD = 'ejemplo2026';

    public function testVerifyAcceptsOnlyTheSamePassword(): void
    {
        $hash = PasswordHasher::hash(self::PASSWORD);

        self::assertTrue(PasswordHasher::verify(self::PASSWORD, $hash));
        self::assertFalse(PasswordHasher::verify('Ejemplo2026', $hash));
        // Los espacios cuentan: no se recortan.
        self::assertFalse(PasswordHasher::verify(self::PASSWORD . ' ', $hash));
    }

    public function testSamePasswordGetsDifferentHashes(): void
    {
        self::assertNotSame(PasswordHasher::hash(self::PASSWORD), PasswordHasher::hash(self::PASSWORD));
    }

    public function testNeedsRehashOnlyWithOtherCost(): void
    {
        $lowCost = password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]);

        self::assertTrue(PasswordHasher::needsRehash($lowCost));
        self::assertFalse(PasswordHasher::needsRehash(PasswordHasher::hash(self::PASSWORD)));
    }

    /**
     * No se mide el tiempo, porque cambia de una computadora a otra. Que tarde
     * lo mismo lo asegura que los dos hash tengan el mismo costo.
     */
    public function testDummyHashHasSameAlgorithmAndCostAsRealOnes(): void
    {
        $dummy = (new ReflectionClassConstant(PasswordHasher::class, 'DUMMY_HASH'))->getValue();
        $expected = ['algo' => PASSWORD_BCRYPT, 'algoName' => 'bcrypt', 'options' => ['cost' => 12]];

        self::assertSame(60, strlen($dummy));
        self::assertSame($expected, password_get_info($dummy));
        self::assertSame($expected, password_get_info(PasswordHasher::hash(self::PASSWORD)));
        // Un hash mal formado haría que crypt() falle de inmediato, con "*0".
        self::assertSame(60, strlen(crypt(self::PASSWORD, $dummy)));
    }

    public function testVerifyDummyDoesNotFail(): void
    {
        $this->expectNotToPerformAssertions();

        PasswordHasher::verifyDummy(self::PASSWORD);
        PasswordHasher::verifyDummy('');
    }
}
