<?php

// Comprueba que editar una producción conserve lo que ya tenía aunque esté
// inactivo, y que no deje cambiar a otro inactivo.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php.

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
use PHPUnit\Framework\TestCase;

final class InactiveDataTest extends TestCase
{
    /** 2027-01-15 09:00:00 UTC, viernes: una hora después de registrarla. */
    private const NOW = 1_800_003_600;

    private const INACTIVE = ['is_active' => false];

    private static Connection $connection;
    private static AuthTables $users;
    private static CatalogTables $catalogs;
    private static ProductionTables $tables;

    private User $actor;
    private int $unitId;

    /** @var array{product_id: int, section_id: int, processed_by: int} Todos inactivos. */
    private array $inactive;

    /** Usa los de arriba. */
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

        $this->actor = new User(self::$users->insertUser(), 'Ana Mora', AuthTables::EMAIL, Role::Professor, false);
        $this->unitId = self::$catalogs->insertUnit();
        $this->inactive = $this->insertInactive('uno');
        $this->id = $this->insertProduction($this->inactive);
    }

    protected function tearDown(): void
    {
        self::$tables->drop();
        self::$catalogs->drop();
        self::$users->drop();
    }

    public function testKeepsThemWhenEditingAnotherField(): void
    {
        self::service()->update($this->id, ['quantity' => '15'], $this->actor);

        $this->assertOnlyQuantityChanged();
    }

    public function testKeepsThemWhenTheSameIdsArrive(): void
    {
        self::service()->update($this->id, [...$this->inactive, 'quantity' => '15'], $this->actor);

        $this->assertOnlyQuantityChanged();
    }

    public function testOnlyTheSameIdsIsNotAChange(): void
    {
        $before = self::$tables->productions();

        self::service()->update($this->id, $this->inactive, $this->actor);

        self::assertSame($before, self::$tables->productions());
        self::assertSame([], self::$tables->changeLog());
    }

    public function testCannotChangeToAnotherInactive(): void
    {
        $others = $this->insertInactive('dos');
        $before = self::$tables->productions();
        $messages = [
            'product_id' => 'Elija un producto activo.',
            'section_id' => 'Elija una sección activa.',
            'processed_by' => 'Elija una persona con la cuenta activa.',
        ];

        foreach ($messages as $field => $message) {
            $this->assertInvalid([$field => $message], [$field => $others[$field]]);
        }

        $this->assertInvalid($messages, $others);
        self::assertSame($before, self::$tables->productions());
        self::assertSame([], self::$tables->changeLog());
    }

    /**
     * Conservarla inactiva no la libra de las demás reglas.
     */
    public function testInactiveSectionMustStillBeFromTheSameYear(): void
    {
        $this->assertInvalid(
            ['section_id' => 'Elija una sección del mismo año que la fecha.'],
            ['production_date' => '2026-12-31'],
        );
    }

    public function testKeepsTheOldUnitOfTheProduct(): void
    {
        // El producto ahora se mide en cajas, y los kilogramos están inactivos.
        $box = self::$catalogs->insertUnit(['name' => 'Caja', 'symbol' => 'caja', 'allows_decimals' => false]);
        $productId = self::$catalogs->insertProduct($box, ['name' => 'Ahora por caja']);
        self::$connection->execute('UPDATE units SET is_active = 0 WHERE id = ?', [$this->unitId]);
        $id = $this->insertProduction(['product_id' => $productId]);

        // Si tomara la de cajas, no aceptaría decimales.
        $production = self::service()->update($id, ['product_id' => $productId, 'quantity' => '3.25'], $this->actor);

        self::assertSame('3.25', $production->quantity);
        self::assertSame($this->unitId, $production->unit['id']);
        self::assertSame(
            [['field' => 'quantity', 'from' => '12.50', 'to' => '3.25']],
            json_decode(self::$tables->changeLog()[0]['changes'], true),
        );
    }

    private function assertOnlyQuantityChanged(): void
    {
        $saved = self::$tables->productions()[0];

        self::assertSame('15.00', $saved['quantity']);
        self::assertSame($this->inactive, array_intersect_key($saved, $this->inactive));
        self::assertSame(
            [['field' => 'quantity', 'from' => '12.50', 'to' => '15.00']],
            json_decode(self::$tables->changeLog()[0]['changes'], true),
        );
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, mixed> $input
     */
    private function assertInvalid(array $fields, array $input): void
    {
        try {
            self::service()->update($this->id, $input, $this->actor);
        } catch (ApiError $error) {
            self::assertSame(422, $error->status());
            // Sin exigir el orden: en JSON no significa nada.
            self::assertEquals($fields, $error->fields());

            return;
        }

        self::fail('Se esperaba un ApiError.');
    }

    /**
     * @return array{product_id: int, section_id: int, processed_by: int}
     */
    private function insertInactive(string $name): array
    {
        return [
            'product_id' => self::$catalogs->insertProduct($this->unitId, ['name' => $name, ...self::INACTIVE]),
            'section_id' => self::$catalogs->insertSection(['name' => $name, ...self::INACTIVE]),
            'processed_by' => self::$users->insertUser(['email' => "{$name}@example.com", ...self::INACTIVE]),
        ];
    }

    /**
     * @param array<string, int> $values
     */
    private function insertProduction(array $values): int
    {
        return self::$tables->insertProduction([
            ...$this->inactive,
            'unit_id' => $this->unitId,
            'registered_by' => $this->actor->id,
            ...$values,
        ]);
    }

    private static function service(): ProductionService
    {
        return new ProductionService(self::$connection, static fn (): int => self::NOW);
    }
}
