<?php

// Comprueba qué se guarda al registrar una producción y qué se rechaza.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php. Los errores
// de forma están en Unit/Productions/.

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

final class CreateProductionTest extends TestCase
{
    /** 2027-01-15 08:00:00 UTC, viernes también en Costa Rica. */
    private const NOW = 1_800_000_000;
    private const NOW_TEXT = '2027-01-15 08:00:00';

    private const PRODUCT_NOT_ACTIVE = ['product_id' => 'Elija un producto activo.'];
    private const SECTION_NOT_ACTIVE = ['section_id' => 'Elija una sección activa.'];
    private const SECTION_OTHER_YEAR = ['section_id' => 'Elija una sección del mismo año que la fecha.'];
    private const NO_DECIMALS = ['quantity' => 'Esta unidad no acepta decimales.'];
    private const PERSON_NOT_ACTIVE = ['processed_by' => 'Elija una persona con la cuenta activa.'];

    private static Connection $connection;
    private static AuthTables $users;
    private static CatalogTables $catalogs;
    private static ProductionTables $tables;

    /** Quien registra. */
    private User $actor;

    private int $kilogram;

    /** No acepta decimales. */
    private int $box;

    private int $productId;
    private int $sectionId;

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

        $this->actor = self::user(self::$users->insertUser(), 'Ana Mora');
        // Va primero para que el id del producto y el de su unidad sean
        // distintos: si se confundieran, la prueba lo vería.
        $this->box = self::$catalogs->insertUnit([
            'name' => 'Caja',
            'symbol' => 'caja',
            'allows_decimals' => false,
        ]);
        $this->kilogram = self::$catalogs->insertUnit();
        $this->productId = self::$catalogs->insertProduct($this->kilogram);
        $this->sectionId = self::$catalogs->insertSection();
    }

    protected function tearDown(): void
    {
        self::$tables->drop();
        self::$catalogs->drop();
        self::$users->drop();
    }

    public function testCreate(): void
    {
        $production = self::service()->create($this->input(), $this->actor);

        self::assertSame(
            [[
                'id' => $production->id,
                'production_date' => '2027-01-15',
                'product_id' => $this->productId,
                'section_id' => $this->sectionId,
                'quantity' => '12.50',
                'unit_id' => $this->kilogram,
                'raw_materials' => "Piña\nAzúcar",
                'registered_by' => $this->actor->id,
                'processed_by' => $this->actor->id,
                'created_at' => self::NOW_TEXT,
                'updated_at' => self::NOW_TEXT,
                'voided_at' => null,
                'voided_by' => null,
                'void_reason' => null,
            ]],
            self::$tables->productions(),
        );

        self::assertSame('PM-0001', $production->code);
        self::assertSame('2027-01-15', $production->productionDate);
        self::assertSame(['id' => $this->productId, 'name' => 'Producto de ejemplo'], $production->product);
        self::assertSame(['id' => $this->sectionId, 'name' => '10-1', 'school_year' => 2027], $production->section);
        self::assertSame('12.50', $production->quantity);
        self::assertSame(
            ['id' => $this->kilogram, 'name' => 'Kilogramo', 'symbol' => 'kg', 'allows_decimals' => true],
            $production->unit,
        );
        self::assertSame("Piña\nAzúcar", $production->rawMaterials);
        self::assertSame(['id' => $this->actor->id, 'full_name' => 'Ana Mora'], $production->registeredBy);
        self::assertSame(['id' => $this->actor->id, 'full_name' => 'Ana Mora'], $production->processedBy);
        self::assertSame('registered', $production->status);
        self::assertSame(self::NOW, $production->createdAt->getTimestamp());
        self::assertSame(self::NOW, $production->updatedAt->getTimestamp());
        self::assertEquals($production, self::service()->find($production->id));
    }

    public function testRegisteredByOneAndProcessedByAnother(): void
    {
        $otherId = $this->insertOther();

        $production = self::service()->create(
            // registered_by lo pone el sistema: el del pedido se ignora.
            $this->input(['processed_by' => $otherId, 'registered_by' => $otherId]),
            $this->actor,
        );

        self::assertSame(['id' => $this->actor->id, 'full_name' => 'Ana Mora'], $production->registeredBy);
        self::assertSame(['id' => $otherId, 'full_name' => 'Luis Vega'], $production->processedBy);
    }

    public function testChangeLog(): void
    {
        $otherId = $this->insertOther();
        $production = self::service()->create($this->input(['processed_by' => $otherId]), $this->actor);

        $rows = self::$tables->changeLog();
        self::assertCount(1, $rows);
        $changes = $rows[0]['changes'];
        unset($rows[0]['id'], $rows[0]['changes']);

        self::assertSame(
            [
                'production_id' => $production->id,
                'user_id' => $this->actor->id,
                'user_name' => 'Ana Mora',
                'user_role' => 'professor',
                'action' => 'create',
                'reason' => null,
                'created_at' => self::NOW_TEXT,
            ],
            $rows[0],
        );
        self::assertSame(
            [
                ['field' => 'production_date', 'from' => null, 'to' => '2027-01-15'],
                [
                    'field' => 'product',
                    'from' => null,
                    'to' => ['id' => $this->productId, 'name' => 'Producto de ejemplo'],
                ],
                ['field' => 'section', 'from' => null, 'to' => ['id' => $this->sectionId, 'name' => '10-1']],
                ['field' => 'quantity', 'from' => null, 'to' => '12.50'],
                ['field' => 'unit', 'from' => null, 'to' => ['id' => $this->kilogram, 'name' => 'Kilogramo']],
                ['field' => 'raw_materials', 'from' => null, 'to' => "Piña\nAzúcar"],
                ['field' => 'processed_by', 'from' => null, 'to' => ['id' => $otherId, 'name' => 'Luis Vega']],
            ],
            json_decode($changes, true, flags: JSON_THROW_ON_ERROR),
        );
        // Con las tildes tal cual, para que se pueda leer desde la base.
        self::assertStringContainsString('Piña', $changes);
    }

    /**
     * @param array<string, string> $error
     */
    #[DataProvider('missingReferences')]
    public function testReferenceMustExist(string $field, int $id, array $error): void
    {
        $this->assertRejected($error, [$field => $id]);
    }

    /**
     * @return array<string, array{string, int, array<string, string>}>
     */
    public static function missingReferences(): array
    {
        $cases = [];

        foreach ([self::PRODUCT_NOT_ACTIVE, self::SECTION_NOT_ACTIVE, self::PERSON_NOT_ACTIVE] as $error) {
            $field = array_key_first($error);

            foreach (['missing' => 999, 'zero' => 0, 'negative' => -1, 'huge' => PHP_INT_MAX] as $name => $id) {
                $cases["{$field} {$name}"] = [$field, $id, $error];
            }
        }

        return $cases;
    }

    public function testProductMustBeActive(): void
    {
        $id = self::$catalogs->insertProduct($this->kilogram, ['name' => 'Inactivo', 'is_active' => false]);

        $this->assertRejected(self::PRODUCT_NOT_ACTIVE, ['product_id' => $id]);
    }

    public function testSectionMustBeActive(): void
    {
        $id = self::$catalogs->insertSection(['name' => '10-2', 'is_active' => false]);

        $this->assertRejected(self::SECTION_NOT_ACTIVE, ['section_id' => $id]);
    }

    public function testProcessorMustBeActive(): void
    {
        $this->assertRejected(self::PERSON_NOT_ACTIVE, ['processed_by' => $this->insertOther(['is_active' => false])]);
    }

    public function testSectionMustBeFromTheSameYear(): void
    {
        $id = self::$catalogs->insertSection(['school_year' => 2026]);

        $this->assertRejected(self::SECTION_OTHER_YEAR, ['section_id' => $id]);
        // 31 de diciembre de 2026, jueves: ahora es la fecha la de otro año.
        $this->assertRejected(self::SECTION_OTHER_YEAR, ['production_date' => '2026-12-31']);

        $production = self::service()->create(
            $this->input(['section_id' => $id, 'production_date' => '2026-12-31']),
            $this->actor,
        );
        self::assertSame(2026, $production->section['school_year']);
    }

    public function testInactiveSectionFromAnotherYearHasOneError(): void
    {
        $id = self::$catalogs->insertSection(['school_year' => 2026, 'is_active' => false]);

        $this->assertRejected(self::SECTION_NOT_ACTIVE, ['section_id' => $id]);
    }

    /**
     * Un domingo de 2027 y un día que no existe: con ninguno se compara el año.
     */
    #[DataProvider('invalidDates')]
    public function testInvalidDateDoesNotReportTheYear(string $date, string $error): void
    {
        $id = self::$catalogs->insertSection(['school_year' => 2026]);

        $this->assertRejected(['production_date' => $error], ['section_id' => $id, 'production_date' => $date]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidDates(): array
    {
        return [
            'sunday' => ['2027-01-10', 'La fecha debe ser de lunes a viernes.'],
            'unreal' => ['2027-02-30', 'La fecha no es válida.'],
        ];
    }

    public function testUnitWithoutDecimals(): void
    {
        $id = self::$catalogs->insertProduct($this->box, ['name' => 'Por caja']);

        $this->assertRejected(self::NO_DECIMALS, ['product_id' => $id, 'quantity' => '12.50']);

        $production = self::service()->create(
            $this->input(['product_id' => $id, 'quantity' => '12.00']),
            $this->actor,
        );
        self::assertSame('12.00', $production->quantity);
        self::assertSame($this->box, $production->unit['id']);
    }

    public function testInvalidProductDoesNotReportTheDecimals(): void
    {
        $id = self::$catalogs->insertProduct($this->box, ['name' => 'Inactivo', 'is_active' => false]);

        $this->assertRejected(self::PRODUCT_NOT_ACTIVE, ['product_id' => $id, 'quantity' => '12.50']);
    }

    public function testEveryDatabaseErrorTogether(): void
    {
        $this->assertRejected(
            [...self::SECTION_OTHER_YEAR, ...self::NO_DECIMALS, ...self::PERSON_NOT_ACTIVE],
            [
                'product_id' => self::$catalogs->insertProduct($this->box, ['name' => 'Por caja']),
                'section_id' => self::$catalogs->insertSection(['school_year' => 2026]),
                'processed_by' => $this->insertOther(['is_active' => false]),
            ],
        );
    }

    public function testShapeErrorsGoWithTheOthers(): void
    {
        $this->assertRejected(
            [
                ...self::PRODUCT_NOT_ACTIVE,
                ...self::SECTION_NOT_ACTIVE,
                'production_date' => 'Escriba la fecha.',
                'quantity' => 'La cantidad debe ser mayor que cero.',
                'raw_materials' => 'Escriba la materia prima.',
                'processed_by' => 'Elija quién la procesó.',
            ],
            [
                'production_date' => '',
                'product_id' => 999,
                'section_id' => 999,
                'quantity' => 0,
                'raw_materials' => ' ',
                'processed_by' => null,
            ],
        );
    }

    /**
     * El nombre no cabe en change_log.user_name: falla ese guardado, cuando la
     * producción ya se insertó.
     */
    public function testNothingIsSavedIfTheChangeLogFails(): void
    {
        $actor = self::user($this->actor->id, str_repeat('a', 101));

        try {
            self::service()->create($this->input(), $actor);
            self::fail('Se esperaba un PDOException.');
        } catch (PDOException $error) {
            self::assertStringContainsString('user_name', $error->getMessage());
        }

        $this->assertNothingSaved();
    }

    public function testFindMissing(): void
    {
        try {
            self::service()->find(999);
        } catch (ApiError $error) {
            self::assertSame(404, $error->status());

            return;
        }

        self::fail('Se esperaba un ApiError.');
    }

    /**
     * El estado sale del historial, que aquí se llena a mano.
     */
    public function testStatusIsEditedAfterAnUpdate(): void
    {
        $id = self::service()->create($this->input(), $this->actor)->id;
        $otherId = self::service()->create($this->input(), $this->actor)->id;
        self::$connection->execute(
            "INSERT INTO change_log (production_id, user_id, user_name, user_role, action, changes, created_at)
            VALUES (?, ?, 'Ana Mora', 'professor', 'update', '[]', ?)",
            [$id, $this->actor->id, self::NOW_TEXT],
        );

        self::assertSame('edited', self::service()->find($id)->status);
        self::assertSame('registered', self::service()->find($otherId)->status);
    }

    /**
     * También revisa que no se haya guardado nada.
     *
     * @param array<string, string> $fields
     * @param array<string, mixed> $values Los datos que cambian en el pedido.
     */
    private function assertRejected(array $fields, array $values): void
    {
        try {
            self::service()->create($this->input($values), $this->actor);
            self::fail('Se esperaba un ApiError.');
        } catch (ApiError $error) {
            self::assertSame(422, $error->status());
            self::assertSame('validation_failed', $error->errorCode());
            // El orden de los campos no es parte del contrato.
            self::assertEquals($fields, $error->fields());
        }

        $this->assertNothingSaved();
    }

    private function assertNothingSaved(): void
    {
        self::assertSame([], self::$tables->productions());
        self::assertSame([], self::$tables->changeLog());
    }

    /**
     * @param array<string, mixed> $values Los datos que deben ser distintos.
     * @return array<string, mixed>
     */
    private function input(array $values = []): array
    {
        return [
            'production_date' => '2027-01-15',
            'product_id' => $this->productId,
            'section_id' => $this->sectionId,
            'quantity' => '12.5',
            'raw_materials' => " Piña\nAzúcar ",
            'processed_by' => $this->actor->id,
            ...$values,
        ];
    }

    /**
     * @param array<string, bool|int|string|null> $values
     */
    private function insertOther(array $values = []): int
    {
        return self::$users->insertUser(['full_name' => 'Luis Vega', 'email' => 'luis@example.com', ...$values]);
    }

    private static function user(int $id, string $fullName): User
    {
        return new User($id, $fullName, AuthTables::EMAIL, Role::Professor, false);
    }

    private static function service(): ProductionService
    {
        return new ProductionService(self::$connection, static fn (): int => self::NOW);
    }
}
