<?php

// Comprueba quién puede editar una producción, según su rol y quién la registró.

declare(strict_types=1);

namespace App\Tests\Unit\Productions;

use App\Auth\Role;
use App\Auth\User;
use App\Productions\ProductionPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProductionPolicyTest extends TestCase
{
    private const USER_ID = 4;
    private const OTHER_ID = 5;

    #[DataProvider('permissions')]
    public function testCanEdit(Role $role, bool $own, bool $others): void
    {
        $user = new User(self::USER_ID, 'Persona de Ejemplo', 'persona@example.com', $role, false);

        self::assertSame($own, ProductionPolicy::canEdit($user, self::USER_ID));
        self::assertSame($others, ProductionPolicy::canEdit($user, self::OTHER_ID));
    }

    /**
     * @return array<string, array{Role, bool, bool}> El rol, y si edita las que
     *     registró y las de otra persona.
     */
    public static function permissions(): array
    {
        return [
            'admin' => [Role::Admin, true, true],
            'administration' => [Role::Administration, true, true],
            'professor' => [Role::Professor, true, false],
        ];
    }

    public function testEveryRoleIsDecided(): void
    {
        // Con un rol nuevo sin decidir, el match de la política falla.
        foreach (Role::cases() as $role) {
            $user = new User(self::USER_ID, 'Persona de Ejemplo', 'persona@example.com', $role, false);

            self::assertTrue(ProductionPolicy::canEdit($user, self::USER_ID));
        }
    }
}
