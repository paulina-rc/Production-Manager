<?php

// Comprueba qué cambios de una producción van al historial y con qué forma.

declare(strict_types=1);

namespace App\Tests\Unit\Productions;

use App\Productions\Production;
use App\Productions\ProductionChanges;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProductionChangesTest extends TestCase
{
    public function testEveryFieldOnCreate(): void
    {
        self::assertSame(
            [
                ['field' => 'production_date', 'from' => null, 'to' => '2027-01-15'],
                ['field' => 'product', 'from' => null, 'to' => ['id' => 5, 'name' => 'Producto de ejemplo']],
                ['field' => 'section', 'from' => null, 'to' => ['id' => 3, 'name' => '10-3']],
                ['field' => 'quantity', 'from' => null, 'to' => '12.50'],
                ['field' => 'unit', 'from' => null, 'to' => ['id' => 1, 'name' => 'Kilogramo']],
                ['field' => 'raw_materials', 'from' => null, 'to' => 'Materia prima de ejemplo'],
                ['field' => 'processed_by', 'from' => null, 'to' => ['id' => 4, 'name' => 'Persona de Ejemplo']],
            ],
            ProductionChanges::between(null, self::production()),
        );
    }

    /**
     * @param array<string, mixed> $values
     * @param list<array<string, mixed>> $expected
     */
    #[DataProvider('edits')]
    public function testOnlyChangedFieldsOnUpdate(array $values, array $expected): void
    {
        self::assertSame($expected, ProductionChanges::between(self::production(), self::production($values)));
    }

    /**
     * @return array<string, array{array<string, mixed>, list<array<string, mixed>>}>
     */
    public static function edits(): array
    {
        $liter = ['id' => 2, 'name' => 'Litro', 'symbol' => 'L', 'allows_decimals' => true];

        return [
            'nothing' => [[], []],
            'date' => [
                ['productionDate' => '2027-01-14'],
                [['field' => 'production_date', 'from' => '2027-01-15', 'to' => '2027-01-14']],
            ],
            'product and unit' => [
                ['product' => ['id' => 6, 'name' => 'Otro producto'], 'unit' => $liter],
                [
                    [
                        'field' => 'product',
                        'from' => ['id' => 5, 'name' => 'Producto de ejemplo'],
                        'to' => ['id' => 6, 'name' => 'Otro producto'],
                    ],
                    [
                        'field' => 'unit',
                        'from' => ['id' => 1, 'name' => 'Kilogramo'],
                        'to' => ['id' => 2, 'name' => 'Litro'],
                    ],
                ],
            ],
            // Se llaman igual, pero son dos secciones.
            'section with the same name' => [
                ['section' => ['id' => 9, 'name' => '10-3', 'school_year' => 2026]],
                [['field' => 'section', 'from' => ['id' => 3, 'name' => '10-3'], 'to' => ['id' => 9, 'name' => '10-3']]],
            ],
            'quantity' => [
                ['quantity' => '12.05'],
                [['field' => 'quantity', 'from' => '12.50', 'to' => '12.05']],
            ],
            'raw materials' => [
                ['rawMaterials' => "Leche\nSal"],
                [['field' => 'raw_materials', 'from' => 'Materia prima de ejemplo', 'to' => "Leche\nSal"]],
            ],
            'processor' => [
                ['processedBy' => ['id' => 8, 'full_name' => 'Otra Persona']],
                [[
                    'field' => 'processed_by',
                    'from' => ['id' => 4, 'name' => 'Persona de Ejemplo'],
                    'to' => ['id' => 8, 'name' => 'Otra Persona'],
                ]],
            ],
            'only names' => [
                [
                    'product' => ['id' => 5, 'name' => 'Nombre corregido'],
                    'section' => ['id' => 3, 'name' => '10-4', 'school_year' => 2027],
                    'unit' => ['id' => 1, 'name' => 'Kilo', 'symbol' => 'k', 'allows_decimals' => false],
                    'processedBy' => ['id' => 4, 'full_name' => 'Nombre Corregido'],
                ],
                [],
            ],
            // No son datos que alguien edite.
            'state and time' => [
                ['status' => 'edited', 'updatedAt' => new DateTimeImmutable('2027-01-16 08:00:00 UTC')],
                [],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $values Los datos que deben ser distintos.
     */
    private static function production(array $values = []): Production
    {
        $time = new DateTimeImmutable('2027-01-15 08:00:00 UTC');

        return new Production(...[
            'id' => 7,
            'code' => 'PM-0007',
            'productionDate' => '2027-01-15',
            'product' => ['id' => 5, 'name' => 'Producto de ejemplo'],
            'section' => ['id' => 3, 'name' => '10-3', 'school_year' => 2027],
            'quantity' => '12.50',
            'unit' => ['id' => 1, 'name' => 'Kilogramo', 'symbol' => 'kg', 'allows_decimals' => true],
            'rawMaterials' => 'Materia prima de ejemplo',
            'registeredBy' => ['id' => 4, 'full_name' => 'Persona de Ejemplo'],
            'processedBy' => ['id' => 4, 'full_name' => 'Persona de Ejemplo'],
            'status' => 'registered',
            'voidedAt' => null,
            'voidedBy' => null,
            'voidReason' => null,
            'createdAt' => $time,
            'updatedAt' => $time,
            ...$values,
        ]);
    }
}
