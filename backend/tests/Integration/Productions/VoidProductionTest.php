<?php

// Comprueba quién puede anular una producción, qué se guarda y qué se rechaza.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php. Los motivos
// que no se aceptan están en Unit/Productions/ChangeReasonTest.php.

declare(strict_types=1);

namespace App\Tests\Integration\Productions;

use App\Auth\Role;
use App\Auth\User;
use App\Database\Connection;
use App\Http\ApiError;
use App\Productions\ProductionService;
use App\Tests\Support\AuthTables;
use App\Tests\Support\CatalogTables;
use App\Tests\Support\ProductionTables;
use App\Tests\Support\TestDatabase;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VoidProductionTest extends TestCase
{
    /** 2027-01-15 09:00:00 UTC: una hora después de registrarla. */
    private const NOW = 1_800_003_600;
    private const NOW_TEXT = '2027-01-15 09:00:00';

    private const REASON = 'Motivo de ejemplo';
    private const INPUT = ['reason' => self::REASON];
    private const NO_REASON = ['reason' => 'Escriba el motivo.'];

    private static Connection $connection;
    private static AuthTables $users;
    private static CatalogTables $catalogs;
    private static ProductionTables $tables;

    /** Quien la registró y la procesó. */
    private User $professor;

    private int $otherId;
    private int $unitId;
    private int $productId;
    private int $sectionId;
    private int $id;

    public static function setUpBeforeClass(): void
    {
        self::$connection = TestDatabase::connect();
        self::$users = new AuthTables(self::$connection);
        self::$catalogs = new CatalogTables(self::$connection);
        self::$tables = new ProductionTables(self::$connection);
    }

    protected function setUp(): void
    {
        self::$users->create();
        self::$catalogs->create();
        self::$tables->create();

        $this->professor = self::user(self::$users->insertUser(), Role::Professor, 'Ana Mora');
        $this->otherId = self::$users->insertUser(['full_name' => 'Luis Vega', 'email' => 'luis@example.com']);
        $this->unitId = self::$catalogs->insertUnit();
        $this->productId = self::$catalogs->insertProduct($this->unitId);
        $this->sectionId = self::$catalogs->insertSection();
        $this->id = $this->insertProduction();
    }

    protected function tearDown(): void
    {
        self::$tables->drop();
        self::$catalogs->drop();
        self::$users->drop();
    }

    #[DataProvider('roles')]
    public function testVoidsTheOneThatRegistered(Role $role): void
    {
        $id = $this->insertProduction(['registered_by' => $this->otherId]);

        $this->assertVoids($id, $role);
    }

    /**
     * @return array<string, array{Role}>
     */
    public static function roles(): array
    {
        return [...self::rolesThatVoidEverything(), 'professor' => [Role::Professor]];
    }

    #[DataProvider('rolesThatVoidEverything')]
    public function testVoidsTheOneOfAnotherPerson(Role $role): void
    {
        $this->assertVoids($this->id, $role);
    }

    /**
     * @return array<string, array{Role}>
     */
    public static function rolesThatVoidEverything(): array
    {
        return ['admin' => [Role::Admin], 'administration' => [Role::Administration]];
    }

    public function testProfessorCannotVoidTheOneThatOnlyProcessed(): void
    {
        $id = $this->insertProduction(['registered_by' => $this->otherId]);

        // El motivo tampoco sirve, pero el permiso va antes.
        foreach ([self::INPUT, []] as $input) {
            $this->assertRejected(403, 'forbidden', [], $id, $input, $this->professor);
        }
    }

    public function testSavesOnlyTheVoidAndItsHistory(): void
    {
        $this->insertProduction();
        [$before, $other] = self::$tables->productions();

        $production = self::service()->void(
            $this->id,
            // Anular no cambia datos: la cantidad se ignora.
            ['reason' => ' ' . self::REASON . "\n", 'quantity' => '99'],
            self::user($this->otherId, Role::Administration),
        );

        self::assertSame(
            [
                [
                    ...$before,
                    'updated_at' => self::NOW_TEXT,
                    'voided_at' => self::NOW_TEXT,
                    'voided_by' => $this->otherId,
                    'void_reason' => self::REASON,
                ],
                $other,
            ],
            self::$tables->productions(),
        );
        self::assertSame(
            [[
                'id' => 1,
                'production_id' => $this->id,
                'user_id' => $this->otherId,
                'user_name' => 'Luis Vega',
                'user_role' => 'administration',
                'action' => 'void',
                'changes' => '[]',
                'reason' => self::REASON,
                'created_at' => self::NOW_TEXT,
            ]],
            self::$tables->changeLog(),
        );
        self::assertSame('voided', $production->status);
        self::assertEquals(self::service()->find($this->id), $production);
    }

    public function testVoidsAnEditedOne(): void
    {
        self::service()->update($this->id, ['quantity' => '15'], $this->professor);

        $production = self::service()->void($this->id, self::INPUT, $this->professor);

        self::assertSame('voided', $production->status);
        self::assertSame('15.00', $production->quantity);
        self::assertSame(['update', 'void'], array_column(self::$tables->changeLog(), 'action'));
    }

    public function testVoidsWithInactiveData(): void
    {
        $inactive = ['is_active' => false];
        $id = $this->insertProduction([
            'product_id' => self::$catalogs->insertProduct($this->unitId, ['name' => 'Inactivo', ...$inactive]),
            'section_id' => self::$catalogs->insertSection(['name' => '10-2', ...$inactive]),
            'processed_by' => self::$users->insertUser(['email' => 'inactiva@example.com', ...$inactive]),
        ]);

        self::assertTrue(self::service()->void($id, self::INPUT, $this->professor)->isVoided());
    }

    public function testCannotVoidTwice(): void
    {
        self::service()->void($this->id, self::INPUT, $this->professor);
        $admin = self::user($this->otherId, Role::Admin);

        // El motivo tampoco sirve, pero el estado va antes.
        foreach ([['reason' => 'Otro motivo'], []] as $input) {
            $this->assertRejected(
                409,
                'production_voided',
                [],
                $this->id,
                $input,
                $admin,
                'Esta producción está anulada y ya no se puede cambiar.',
            );
        }

        // Sin permiso, no llega a saber que está anulada.
        $otherProfessor = self::user($this->otherId, Role::Professor);
        $this->assertRejected(403, 'forbidden', [], $this->id, self::INPUT, $otherProfessor);
    }

    public function testReasonIsRequired(): void
    {
        $this->assertRejected(422, 'validation_failed', self::NO_REASON, $this->id, [], $this->professor);
    }

    public function testMissingProductionGoesFirst(): void
    {
        $this->assertRejected(404, 'not_found', [], 999, [], $this->professor);
    }

    /**
     * El nombre no cabe en change_log.user_name: falla ese guardado, cuando la
     * producción ya se anuló.
     */
    public function testNothingChangesIfTheChangeLogFails(): void
    {
        $before = self::saved();
        $actor = self::user($this->otherId, Role::Admin, str_repeat('a', 101));

        try {
            self::service()->void($this->id, self::INPUT, $actor);
            self::fail('Se esperaba un PDOException.');
        } catch (PDOException $error) {
            self::assertStringContainsString('user_name', $error->getMessage());
        }

        self::assertSame($before, self::saved());
    }

    /**
     * La anula Luis Vega con ese rol.
     */
    private function assertVoids(int $id, Role $role): void
    {
        $production = self::service()->void($id, self::INPUT, self::user($this->otherId, $role));

        self::assertSame('voided', $production->status);
        self::assertSame(['id' => $this->otherId, 'full_name' => 'Luis Vega'], $production->voidedBy);
        self::assertSame([$role->value], array_column(self::$tables->changeLog(), 'user_role'));
    }

    /**
     * También revisa que no haya cambiado nada.
     *
     * @param array<string, string> $fields
     * @param array<string, mixed> $input
     * @param string|null $message null si no se revisa.
     */
    private function assertRejected(
        int $status,
        string $code,
        array $fields,
        int $id,
        array $input,
        User $actor,
        ?string $message = null,
    ): void {
        $before = self::saved();

        try {
            self::service()->void($id, $input, $actor);
        } catch (ApiError $error) {
            self::assertSame([$status, $code, $fields], [$error->status(), $error->errorCode(), $error->fields()]);
            self::assertSame($message ?? $error->getMessage(), $error->getMessage());
            self::assertSame($before, self::saved());

            return;
        }

        self::fail('Se esperaba un ApiError.');
    }

    /**
     * Crea una producción que registró y procesó Ana Mora.
     *
     * @param array<string, int|string> $values Las columnas que deben ser
     *     distintas.
     */
    private function insertProduction(array $values = []): int
    {
        return self::$tables->insertProduction([
            'product_id' => $this->productId,
            'section_id' => $this->sectionId,
            'unit_id' => $this->unitId,
            'registered_by' => $this->professor->id,
            'processed_by' => $this->professor->id,
            ...$values,
        ]);
    }

    /**
     * @return array{list<array<string, mixed>>, list<array<string, mixed>>} Las
     *     filas de las dos tablas.
     */
    private static function saved(): array
    {
        return [self::$tables->productions(), self::$tables->changeLog()];
    }

    private static function user(int $id, Role $role, string $fullName = 'Luis Vega'): User
    {
        return new User($id, $fullName, AuthTables::EMAIL, $role, false);
    }

    private static function service(): ProductionService
    {
        return new ProductionService(self::$connection, static fn (): int => self::NOW);
    }
}
