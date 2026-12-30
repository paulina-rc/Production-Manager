<?php

// Comprueba qué datos de una producción se aceptan y qué mensaje lleva cada error.

declare(strict_types=1);

namespace App\Tests\Unit\Productions;

use App\Http\ApiError;
use App\Productions\ProductionInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Los casos límite de la fecha y la cantidad están en ProductionDateTest y
 * QuantityTest.
 */
final class ProductionInputTest extends TestCase
{
    /** 2027-01-15 08:00:00 UTC, viernes también en Costa Rica. */
    private const NOW = 1_800_000_000;

    private const VALID = [
        'production_date' => '2027-01-15',
        'product_id' => 5,
        'section_id' => 3,
        'quantity' => '12.50',
        'raw_materials' => 'Materia prima de ejemplo',
        'processed_by' => 4,
    ];

    private const ALL_MISSING = [
        'production_date' => 'Escriba la fecha.',
        'product_id' => 'Elija un producto.',
        'section_id' => 'Elija una sección.',
        'quantity' => 'Escriba la cantidad.',
        'raw_materials' => 'Escriba la materia prima.',
        'processed_by' => 'Elija quién la procesó.',
    ];

    public function testValidData(): void
    {
        // Los tres últimos los pone el sistema: se ignoran.
        $data = [...self::VALID, 'unit_id' => 9, 'registered_by' => 9, 'code' => 'PM-0009'];

        $onCreate = ProductionInput::forCreate($data, self::NOW);
        $onUpdate = ProductionInput::forUpdate($data, self::NOW);

        self::assertSame(self::VALID, $onCreate->values);
        self::assertSame([], $onCreate->errors);
        self::assertSame(self::VALID, $onUpdate->values);
        self::assertSame([], $onUpdate->errors);
    }

    public function testMissingDataOnCreate(): void
    {
        $input = ProductionInput::forCreate([], self::NOW);

        self::assertSame([], $input->values);
        self::assertSame(self::ALL_MISSING, $input->errors);
    }

    public function testNullIsAnErrorOnUpdate(): void
    {
        $input = ProductionInput::forUpdate(array_fill_keys(array_keys(self::VALID), null), self::NOW);

        self::assertSame([], $input->values);
        self::assertSame(self::ALL_MISSING, $input->errors);
    }

    /**
     * El campo con error no llega a values, y los demás sí.
     */
    #[DataProvider('invalidFields')]
    public function testInvalidFields(string $field, mixed $value, string $error): void
    {
        $validRest = self::VALID;
        unset($validRest[$field]);

        $onCreate = ProductionInput::forCreate([...self::VALID, $field => $value], self::NOW);
        $onUpdate = ProductionInput::forUpdate([$field => $value], self::NOW);

        self::assertSame([$field => $error], $onCreate->errors);
        self::assertSame($validRest, $onCreate->values);
        self::assertSame([$field => $error], $onUpdate->errors);
        self::assertSame([], $onUpdate->values);
    }

    /**
     * @return array<string, array{string, mixed, string}>
     */
    public static function invalidFields(): array
    {
        $noMaterials = self::ALL_MISSING['raw_materials'];
        $longMaterials = 'La materia prima es muy larga. Use hasta 2000 caracteres.';

        $cases = [
            'unreal date' => ['production_date', '2027-02-30', 'La fecha no es válida.'],
            'weekend' => ['production_date', '2027-01-10', 'La fecha debe ser de lunes a viernes.'],
            'future date' => ['production_date', '2027-01-18', 'La fecha no puede ser futura.'],
            'quantity with comma' => [
                'quantity',
                '12,50',
                'Escriba un número, con punto para los decimales.',
            ],
            'quantity zero' => ['quantity', 0, 'La cantidad debe ser mayor que cero.'],
            'materials empty' => ['raw_materials', '', $noMaterials],
            'materials with only spaces' => ['raw_materials', " \n ", $noMaterials],
            'materials as number' => ['raw_materials', 5, $noMaterials],
            'materials as list' => ['raw_materials', ['Leche'], $noMaterials],
            // Con tildes, para comprobar que no se cuentan bytes.
            'materials with 2001 characters' => ['raw_materials', str_repeat('á', 2001), $longMaterials],
        ];

        foreach (['product_id', 'section_id', 'processed_by'] as $field) {
            $cases["{$field} empty"] = [$field, '', self::ALL_MISSING[$field]];
            $cases["{$field} as text"] = [$field, '5', self::ALL_MISSING[$field]];
            $cases["{$field} with decimals"] = [$field, 5.0, self::ALL_MISSING[$field]];
            $cases["{$field} true"] = [$field, true, self::ALL_MISSING[$field]];
        }

        return $cases;
    }

    #[DataProvider('validMaterials')]
    public function testValidMaterials(string $text, string $expected): void
    {
        $input = ProductionInput::forUpdate(['raw_materials' => $text], self::NOW);

        self::assertSame(['raw_materials' => $expected], $input->values);
        self::assertSame([], $input->errors);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function validMaterials(): array
    {
        return [
            'one character' => ['a', 'a'],
            '2000 characters' => [str_repeat('á', 2000), str_repeat('á', 2000)],
            '2000 characters without the spaces around' => [
                '  ' . str_repeat('á', 2000) . "\n",
                str_repeat('á', 2000),
            ],
            'line breaks inside' => ["\n Leche\n\nSal \n", "Leche\n\nSal"],
        ];
    }

    #[DataProvider('quantities')]
    public function testQuantityIsNormalized(int|float|string $quantity, string $expected): void
    {
        $onCreate = ProductionInput::forCreate([...self::VALID, 'quantity' => $quantity], self::NOW);
        $onUpdate = ProductionInput::forUpdate(['quantity' => $quantity], self::NOW);

        self::assertSame($expected, $onCreate->values['quantity']);
        self::assertSame(['quantity' => $expected], $onUpdate->values);
    }

    /**
     * @return array<string, array{int|float|string, string}>
     */
    public static function quantities(): array
    {
        return ['integer' => [12, '12.00'], 'float' => [12.5, '12.50'], 'text' => [' 007.5 ', '7.50']];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('nothingToChange')]
    public function testNothingToChange(array $data): void
    {
        try {
            ProductionInput::forUpdate($data, self::NOW);
        } catch (ApiError $error) {
            self::assertSame(400, $error->status());
            self::assertSame('bad_request', $error->errorCode());
            self::assertSame('Indique al menos un dato para cambiar.', $error->getMessage());

            return;
        }

        self::fail('Se esperaba un ApiError.');
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function nothingToChange(): array
    {
        return ['empty' => [[]], 'only unknown fields' => [['unit_id' => 1, 'code' => 'PM-0001']]];
    }
}
