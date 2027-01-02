<?php

// Comprueba el estado, los datos y el filtro de las producciones anuladas.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php. Los demás
// filtros están en ListProductionsTest.php.

declare(strict_types=1);

namespace App\Tests\Integration\Productions;

use App\Database\Connection;
use App\Productions\Production;
use App\Productions\ProductionService;
use App\Tests\Support\AuthTables;
use App\Tests\Support\CatalogTables;
use App\Tests\Support\ProductionTables;
use App\Tests\Support\TestDatabase;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VoidedStatusTest extends TestCase
{
    private const VOIDED_AT = '2027-01-18 16:30:00';
    private const REASON = 'Motivo de ejemplo';

    private static Connection $connection;
    private static AuthTables $users;
    private static CatalogTables $catalogs;
    private static ProductionTables $tables;

    /** Quien registra. */
    private int $anaId;

    /** Quien anula. */
    private int $luisId;

    private int $unitId;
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
        $this->anaId = self::$users->insertUser();
        $this->luisId = self::$users->insertUser(['full_name' => 'Luis Vega', 'email' => 'luis@example.com']);
        $this->unitId = self::$catalogs->insertUnit();
        $this->productId = self::$catalogs->insertProduct($this->unitId);
        $this->sectionId = self::$catalogs->insertSection();
    }

    protected function tearDown(): void
    {
        self::$tables->drop();
        self::$catalogs->drop();
        self::$users->drop();
    }

    public function testVoided(): void
    {
        $production = self::service()->find($this->insertVoided('anulada'));

        self::assertTrue($production->isVoided());
        self::assertSame('voided', $production->status);
        self::assertSame(self::VOIDED_AT . ' UTC', $production->voidedAt?->format('Y-m-d H:i:s e'));
        self::assertSame(['id' => $this->luisId, 'full_name' => 'Luis Vega'], $production->voidedBy);
        self::assertSame(self::REASON, $production->voidReason);
        self::assertSame(['id' => $this->anaId, 'full_name' => 'Ana Mora'], $production->registeredBy);
    }

    public function testNotVoided(): void
    {
        $production = self::service()->find($this->insert('registrada'));

        self::assertFalse($production->isVoided());
        self::assertSame('registered', $production->status);
        self::assertNull($production->voidedAt);
        self::assertNull($production->voidedBy);
        self::assertNull($production->voidReason);
    }

    public function testVoidedAfterEditing(): void
    {
        $id = $this->insertVoided('editada y anulada');
        self::$tables->insertChange($id, $this->anaId, 'update');

        self::assertSame('voided', self::service()->find($id)->status);
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('statuses')]
    public function testStatusFilter(?string $status, array $expected): void
    {
        $this->insert('registrada');
        $edited = $this->insert('editada');
        $this->insertVoided('anulada');
        $both = $this->insertVoided('editada y anulada');
        self::$tables->insertChange($edited, $this->anaId, 'update');
        self::$tables->insertChange($both, $this->anaId, 'update');

        $result = self::service()->list(['status' => $status]);

        self::assertSame($expected, array_map(
            static fn (Production $production): string => $production->rawMaterials,
            $result['productions'],
        ));
        self::assertSame(count($expected), $result['total']);
    }

    /**
     * Todas son del mismo día: sale primero la de mayor id.
     *
     * @return array<string, array{string|null, list<string>}>
     */
    public static function statuses(): array
    {
        return [
            'registered' => ['registered', ['registrada']],
            'edited' => ['edited', ['editada']],
            'voided' => ['voided', ['editada y anulada', 'anulada']],
            'none' => [null, ['editada y anulada', 'anulada', 'editada', 'registrada']],
        ];
    }

    public function testDatabaseRejectsAnIncompleteVoid(): void
    {
        $this->expectException(PDOException::class);
        // Con el nombre de la regla, otro error de la base no pasa por este.
        $this->expectExceptionMessageMatches('/ck_productions_void/');

        $this->insert('incompleta', ['voided_at' => self::VOIDED_AT]);
    }

    private function insertVoided(string $name): int
    {
        return $this->insert($name, [
            'voided_at' => self::VOIDED_AT,
            'voided_by' => $this->luisId,
            'void_reason' => self::REASON,
        ]);
    }

    /**
     * @param string $name Va en la materia prima, para reconocerla en la lista.
     * @param array<string, int|string> $values Las columnas que se agregan.
     */
    private function insert(string $name, array $values = []): int
    {
        return self::$tables->insertProduction([
            'raw_materials' => $name,
            'product_id' => $this->productId,
            'section_id' => $this->sectionId,
            'unit_id' => $this->unitId,
            'registered_by' => $this->anaId,
            'processed_by' => $this->anaId,
            ...$values,
        ]);
    }

    private static function service(): ProductionService
    {
        return new ProductionService(self::$connection);
    }
}
