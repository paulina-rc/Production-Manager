<?php

// Comprueba qué se guarda al editar una producción, qué se rechaza y quién puede.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php. Lo inactivo
// está en InactiveDataTest.php y los errores de forma, en Unit/Productions/.

declare(strict_types=1);

namespace App\Tests\Integration\Productions;

use App\Auth\Role;
use App\Auth\User;
use App\Database\Connection;
use App\Http\ApiError;
use App\Productions\Production;
use App\Productions\ProductionService;
use App\Tests\Support\AuthTables;
use App\Tests\Support\CatalogTables;
use App\Tests\Support\ProductionTables;
use App\Tests\Support\TestDatabase;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UpdateProductionTest extends TestCase
{
    /** 2027-01-15 09:00:00 UTC, viernes: una hora después de registrarla. */
    private const NOW = 1_800_003_600;
    private const NOW_TEXT = '2027-01-15 09:00:00';

    private const OTHER_YEAR = ['section_id' => 'Elija una sección del mismo año que la fecha.'];
    private const NO_DECIMALS = ['quantity' => 'Esta unidad no acepta decimales.'];

    private static Connection $connection;
    private static AuthTables $users;
    private static CatalogTables $catalogs;
    private static ProductionTables $tables;

    /** Quien la registró y la procesó. */
    private User $professor;

    private int $otherId;
    private int $kilogram;

    /** No acepta decimales. */
    private int $box;

    private int $productId;
    private int $sectionId;

    /** 12.50 kg del 15 de enero de 2027. */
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

        $this->professor = self::user(self::$users->insertUser(), Role::Professor);
        $this->otherId = self::$users->insertUser(['full_name' => 'Luis Vega', 'email' => 'luis@example.com']);
        $this->box = self::$catalogs->insertUnit([
            'name' => 'Caja',
            'symbol' => 'caja',
            'allows_decimals' => false,
        ]);
        $this->kilogram = self::$catalogs->insertUnit();
        $this->productId = self::$catalogs->insertProduct($this->kilogram);
        $this->sectionId = self::$catalogs->insertSection();
        $this->id = $this->insertProduction();
    }

    protected function tearDown(): void
    {
        self::$tables->drop();
        self::$catalogs->drop();
        self::$users->drop();
    }

    #[DataProvider('ownValues')]
    public function testOwnValues(string $field, mixed $value, string $from, string $to): void
    {
        $this->assertUpdated(
            [$field => $value],
            [$field => $to],
            [['field' => $field, 'from' => $from, 'to' => $to]],
        );
    }

    /**
     * @return array<string, array{string, mixed, string, string}>
     */
    public static function ownValues(): array
    {
        return [
            'date' => ['production_date', '2027-01-14', '2027-01-15', '2027-01-14'],
            'quantity' => ['quantity', 15, '12.50', '15.00'],
            'raw materials' => ['raw_materials', " Piña\nAzúcar ", 'Materia prima de ejemplo', "Piña\nAzúcar"],
        ];
    }

    public function testSection(): void
    {
        $sectionId = self::$catalogs->insertSection(['name' => '10-2']);

        $this->assertUpdated(
            ['section_id' => $sectionId],
            ['section_id' => $sectionId],
            [[
                'field' => 'section',
                'from' => ['id' => $this->sectionId, 'name' => '10-1'],
                'to' => ['id' => $sectionId, 'name' => '10-2'],
            ]],
        );
    }

    public function testProcessor(): void
    {
        $this->assertUpdated(
            ['processed_by' => $this->otherId],
            ['processed_by' => $this->otherId],
            [[
                'field' => 'processed_by',
                'from' => ['id' => $this->professor->id, 'name' => 'Ana Mora'],
                'to' => ['id' => $this->otherId, 'name' => 'Luis Vega'],
            ]],
        );
    }

    public function testProductWithTheSameUnit(): void
    {
        $productId = self::$catalogs->insertProduct($this->kilogram, ['name' => 'Otro']);

        $this->assertUpdated(
            ['product_id' => $productId],
            ['product_id' => $productId],
            [$this->productChange($productId, 'Otro')],
        );
    }

    public function testProductWithAnotherUnit(): void
    {
        $gram = self::$catalogs->insertUnit(['name' => 'Gramo', 'symbol' => 'g']);
        $productId = self::$catalogs->insertProduct($gram, ['name' => 'Otro']);

        $production = $this->assertUpdated(
            ['product_id' => $productId],
            ['product_id' => $productId, 'unit_id' => $gram],
            [
                $this->productChange($productId, 'Otro'),
                [
                    'field' => 'unit',
                    'from' => ['id' => $this->kilogram, 'name' => 'Kilogramo'],
                    'to' => ['id' => $gram, 'name' => 'Gramo'],
                ],
            ],
        );

        self::assertSame('g', $production->unit['symbol']);
    }

    public function testSeveralFieldsTogether(): void
    {
        $productId = self::$catalogs->insertProduct($this->box, ['name' => 'Por caja']);

        $this->assertUpdated(
            [
                'production_date' => '2027-01-14',
                'product_id' => $productId,
                // Es la que ya tenía: no sale en el historial.
                'section_id' => $this->sectionId,
                'quantity' => '3',
                'raw_materials' => 'Otra',
                'processed_by' => $this->otherId,
                // Lo pone el sistema: se ignora.
                'registered_by' => $this->otherId,
                'unit_id' => $this->kilogram,
            ],
            [
                'production_date' => '2027-01-14',
                'product_id' => $productId,
                'quantity' => '3.00',
                'unit_id' => $this->box,
                'raw_materials' => 'Otra',
                'processed_by' => $this->otherId,
            ],
            [
                ['field' => 'production_date', 'from' => '2027-01-15', 'to' => '2027-01-14'],
                $this->productChange($productId, 'Por caja'),
                ['field' => 'quantity', 'from' => '12.50', 'to' => '3.00'],
                [
                    'field' => 'unit',
                    'from' => ['id' => $this->kilogram, 'name' => 'Kilogramo'],
                    'to' => ['id' => $this->box, 'name' => 'Caja'],
                ],
                ['field' => 'raw_materials', 'from' => 'Materia prima de ejemplo', 'to' => 'Otra'],
                [
                    'field' => 'processed_by',
                    'from' => ['id' => $this->professor->id, 'name' => 'Ana Mora'],
                    'to' => ['id' => $this->otherId, 'name' => 'Luis Vega'],
                ],
            ],
        );
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('sameValues')]
    public function testSameValuesAreNotAChange(array $input): void
    {
        $before = $this->saved();

        $production = self::service()->update($this->id, $input, $this->professor);

        self::assertSame('registered', $production->status);
        self::assertSame($before, $this->saved());
        self::assertSame([], self::$tables->changeLog());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function sameValues(): array
    {
        return [
            'quantity with one decimal' => [['quantity' => '12.5']],
            'quantity as number' => [['quantity' => 12.5]],
            'materials with spaces around' => [['raw_materials' => " Materia prima de ejemplo\n"]],
            'several' => [['production_date' => '2027-01-15', 'quantity' => '012.50']],
        ];
    }

    public function testQuantityIsCheckedWithTheNewUnit(): void
    {
        $productId = self::$catalogs->insertProduct($this->box, ['name' => 'Por caja']);

        // La cantidad no se envía: es la de 12.50 que ya tenía.
        $this->assertRejected(self::NO_DECIMALS, ['product_id' => $productId]);
        $this->assertRejected(self::NO_DECIMALS, ['product_id' => $productId, 'quantity' => '3.5']);
    }

    public function testQuantityIsCheckedWithItsOwnUnit(): void
    {
        $id = $this->insertProduction(['unit_id' => $this->box, 'quantity' => '3.00']);

        $this->assertRejected(self::NO_DECIMALS, ['quantity' => '3.5'], $id);
    }

    public function testDateAndSectionMustEndInTheSameYear(): void
    {
        $sectionId = self::$catalogs->insertSection(['school_year' => 2026]);

        // Jueves. Cada uno por separado dejaría dos años distintos.
        $this->assertRejected(self::OTHER_YEAR, ['production_date' => '2026-12-31']);
        $this->assertRejected(self::OTHER_YEAR, ['section_id' => $sectionId]);

        $production = self::service()->update(
            $this->id,
            ['production_date' => '2026-12-31', 'section_id' => $sectionId],
            $this->professor,
        );

        self::assertSame('2026-12-31', $production->productionDate);
        self::assertSame(2026, $production->section['school_year']);
    }

    /**
     * Con un dato no válido no se revisa la regla que lo compara con otro.
     */
    public function testInvalidFieldsKeepTheirOwnError(): void
    {
        $sectionId = self::$catalogs->insertSection(['school_year' => 2026]);
        $id = $this->insertProduction(['unit_id' => $this->box, 'quantity' => '3.00']);

        $this->assertRejected(
            ['production_date' => 'La fecha no es válida.'],
            ['production_date' => '2027-02-30', 'section_id' => $sectionId],
        );
        $this->assertRejected(
            ['section_id' => 'Elija una sección.'],
            ['production_date' => '2026-12-31', 'section_id' => null],
        );
        $this->assertRejected(
            ['product_id' => 'Elija un producto.'],
            ['product_id' => null, 'quantity' => '3.5'],
            $id,
        );
        $this->assertRejected(
            ['product_id' => 'Elija un producto activo.'],
            ['product_id' => 999, 'quantity' => '3.5'],
            $id,
        );
    }

    public function testErrorsGoTogether(): void
    {
        $this->assertRejected(
            [
                ...self::OTHER_YEAR,
                ...self::NO_DECIMALS,
                'raw_materials' => 'Escriba la materia prima.',
                'processed_by' => 'Elija una persona con la cuenta activa.',
            ],
            [
                'production_date' => '2026-12-31',
                'product_id' => self::$catalogs->insertProduct($this->box, ['name' => 'Por caja']),
                'raw_materials' => null,
                'processed_by' => 999,
            ],
        );
    }

    public function testNothingToChange(): void
    {
        self::assertApiError(400, [], fn () => self::service()->update($this->id, ['unit_id' => 1], $this->professor));
    }

    /**
     * El nombre no cabe en change_log.user_name: falla ese guardado, cuando la
     * producción ya se cambió.
     */
    public function testNothingChangesIfTheChangeLogFails(): void
    {
        $before = $this->saved();
        $actor = self::user($this->otherId, Role::Admin, str_repeat('a', 101));

        try {
            self::service()->update($this->id, ['quantity' => '15'], $actor);
            self::fail('Se esperaba un PDOException.');
        } catch (PDOException $error) {
            self::assertStringContainsString('user_name', $error->getMessage());
        }

        self::assertSame($before, $this->saved());
        self::assertSame([], self::$tables->changeLog());
    }

    #[DataProvider('rolesThatEditEverything')]
    public function testEditsTheOneOfAnotherPerson(Role $role): void
    {
        $actor = self::user($this->otherId, $role, 'Luis Vega');

        self::assertSame($this->id, self::service()->findEditable($this->id, $actor)->id);
        $production = self::service()->update($this->id, ['quantity' => '15'], $actor);

        // Sigue siendo de quien la registró.
        self::assertSame($this->professor->id, $production->registeredBy['id']);
        $row = self::$tables->changeLog()[0];
        self::assertSame(
            [$this->otherId, 'Luis Vega', $role->value],
            [$row['user_id'], $row['user_name'], $row['user_role']],
        );
    }

    /**
     * @return array<string, array{Role}>
     */
    public static function rolesThatEditEverything(): array
    {
        return ['admin' => [Role::Admin], 'administration' => [Role::Administration]];
    }

    public function testProfessorCannotEditTheOneThatOnlyProcessed(): void
    {
        $id = $this->insertProduction(['registered_by' => $this->otherId]);
        $before = $this->saved($id);

        self::assertApiError(403, [], fn () => self::service()->findEditable($id, $this->professor));
        // Los datos tampoco sirven, pero el permiso va antes.
        foreach ([['quantity' => '15'], ['quantity' => 'x'], []] as $input) {
            self::assertApiError(403, [], fn () => self::service()->update($id, $input, $this->professor));
        }

        self::assertSame($before, $this->saved($id));
        self::assertSame([], self::$tables->changeLog());
    }

    #[DataProvider('rolesThatCouldEditIt')]
    public function testCannotEditAVoidedOne(Role $role): void
    {
        $id = $this->insertVoided();
        $actor = $role === Role::Professor ? $this->professor : self::user($this->otherId, $role, 'Luis Vega');
        $before = $this->saved($id);

        self::assertApiError(409, [], fn () => self::service()->findEditable($id, $actor), 'production_voided');
        // Un valor nuevo, el que ya tenía, uno que no sirve y ningún campo.
        foreach ([['quantity' => '15'], ['quantity' => '12.50'], ['quantity' => 'x'], []] as $input) {
            self::assertApiError(
                409,
                [],
                fn () => self::service()->update($id, $input, $actor),
                'production_voided',
            );
        }

        self::assertSame($before, $this->saved($id));
        self::assertSame([], self::$tables->changeLog());
    }

    /**
     * @return array<string, array{Role}>
     */
    public static function rolesThatCouldEditIt(): array
    {
        return ['who registered it' => [Role::Professor], 'admin' => [Role::Admin]];
    }

    public function testPermissionGoesBeforeVoided(): void
    {
        $id = $this->insertVoided();
        $actor = self::user($this->otherId, Role::Professor, 'Luis Vega');
        $before = $this->saved($id);

        self::assertApiError(403, [], fn () => self::service()->findEditable($id, $actor), 'forbidden');
        self::assertApiError(
            403,
            [],
            fn () => self::service()->update($id, ['quantity' => '15'], $actor),
            'forbidden',
        );

        self::assertSame($before, $this->saved($id));
        self::assertSame([], self::$tables->changeLog());
    }

    public function testMissingProductionGoesFirst(): void
    {
        self::assertApiError(404, [], fn () => self::service()->findEditable(999, $this->professor));
        self::assertApiError(404, [], fn () => self::service()->update(999, [], $this->professor));
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, int|string> $columns Las que deben cambiar, además de
     *     updated_at.
     * @param list<array<string, mixed>> $changes Los del historial.
     */
    private function assertUpdated(array $input, array $columns, array $changes): Production
    {
        $before = $this->saved();

        $production = self::service()->update($this->id, $input, $this->professor);

        self::assertSame([...$before, ...$columns, 'updated_at' => self::NOW_TEXT], $this->saved());
        self::assertSame('edited', $production->status);
        self::assertEquals(self::service()->find($this->id), $production);

        $rows = self::$tables->changeLog();
        self::assertCount(1, $rows);
        self::assertSame($changes, json_decode($rows[0]['changes'], true, flags: JSON_THROW_ON_ERROR));
        unset($rows[0]['id'], $rows[0]['changes']);
        self::assertSame(
            [
                'production_id' => $this->id,
                'user_id' => $this->professor->id,
                'user_name' => 'Ana Mora',
                'user_role' => 'professor',
                'action' => 'update',
                'reason' => null,
                'created_at' => self::NOW_TEXT,
            ],
            $rows[0],
        );

        return $production;
    }

    /**
     * También revisa que no haya cambiado nada.
     *
     * @param array<string, string> $fields
     * @param array<string, mixed> $input
     */
    private function assertRejected(array $fields, array $input, ?int $id = null): void
    {
        $id ??= $this->id;
        $before = $this->saved($id);

        self::assertApiError(422, $fields, fn () => self::service()->update($id, $input, $this->professor));
        self::assertSame($before, $this->saved($id));
        self::assertSame([], self::$tables->changeLog());
    }

    /**
     * @param array<string, string> $fields
     * @param callable(): mixed $action
     * @param string|null $code null si no se revisa.
     */
    private static function assertApiError(
        int $status,
        array $fields,
        callable $action,
        ?string $code = null,
    ): void {
        try {
            $action();
        } catch (ApiError $error) {
            self::assertSame($status, $error->status());
            self::assertSame($code ?? $error->errorCode(), $error->errorCode());
            // Sin exigir el orden: en JSON no significa nada.
            self::assertEquals($fields, $error->fields());

            return;
        }

        self::fail('Se esperaba un ApiError.');
    }

    /**
     * @return array<string, mixed>
     */
    private function productChange(int $id, string $name): array
    {
        return [
            'field' => 'product',
            'from' => ['id' => $this->productId, 'name' => 'Producto de ejemplo'],
            'to' => ['id' => $id, 'name' => $name],
        ];
    }

    /**
     * @param array<string, int|string> $values Las columnas que deben ser
     *     distintas.
     */
    private function insertProduction(array $values = []): int
    {
        return self::$tables->insertProduction([
            'product_id' => $this->productId,
            'section_id' => $this->sectionId,
            'unit_id' => $this->kilogram,
            'registered_by' => $this->professor->id,
            'processed_by' => $this->professor->id,
            ...$values,
        ]);
    }

    /**
     * La registró el profesor y la anuló otra persona.
     */
    private function insertVoided(): int
    {
        return $this->insertProduction([
            'voided_at' => ProductionTables::CREATED_AT,
            'voided_by' => $this->otherId,
            'void_reason' => 'Motivo de ejemplo',
        ]);
    }

    /**
     * @return array<string, mixed> La fila de la producción.
     */
    private function saved(?int $id = null): array
    {
        return array_column(self::$tables->productions(), null, 'id')[$id ?? $this->id];
    }

    private static function user(int $id, Role $role, string $fullName = 'Ana Mora'): User
    {
        return new User($id, $fullName, AuthTables::EMAIL, $role, false);
    }

    private static function service(): ProductionService
    {
        return new ProductionService(self::$connection, static fn (): int => self::NOW);
    }
}
