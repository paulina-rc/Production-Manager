<?php

// Comprueba qué datos de un producto se aceptan y qué mensaje lleva cada error.

declare(strict_types=1);

namespace App\Tests\Unit\Catalogs;

use App\Catalogs\ProductInput;
use App\Http\ApiError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProductInputTest extends TestCase
{
    private const VALID = ['name' => 'Producto de ejemplo', 'default_unit_id' => 3];

    private const NO_NAME = ['name' => 'Escriba el nombre.'];
    private const LONG_NAME = ['name' => 'El nombre es muy largo. Use hasta 150 caracteres.'];
    private const NO_UNIT = ['default_unit_id' => 'Elija una unidad.'];
    private const NO_ACTIVE = ['is_active' => 'Indique si el producto está activo.'];

    public function testCreateTrimsAndIgnoresOtherFields(): void
    {
        $input = ProductInput::forCreate([
            'name' => '  Producto de ejemplo ',
            'default_unit_id' => 3,
            'is_active' => false,
            'otro' => 'x',
        ]);

        self::assertSame(self::VALID, $input->values);
        self::assertSame([], $input->errors);
    }

    public function testLongestNameFits(): void
    {
        // En caracteres y no en bytes: la ñ ocupa dos.
        $name = str_repeat('ñ', 150);

        $input = ProductInput::forCreate([...self::VALID, 'name' => $name]);

        self::assertSame($name, $input->values['name']);
        self::assertSame([], $input->errors);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $errors
     */
    #[DataProvider('invalidForCreate')]
    public function testInvalidForCreate(array $data, array $errors): void
    {
        $input = ProductInput::forCreate($data);

        self::assertSame($errors, $input->errors);
        // Los demás siguen disponibles, para revisarlos con la base.
        self::assertSame(array_diff_key(self::VALID, $errors), $input->values);
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, string>}>
     */
    public static function invalidForCreate(): array
    {
        return [
            'without data' => [[], [...self::NO_NAME, ...self::NO_UNIT]],
            'name null' => [[...self::VALID, 'name' => null], self::NO_NAME],
            'name with only spaces' => [[...self::VALID, 'name' => '  '], self::NO_NAME],
            'name not text' => [[...self::VALID, 'name' => 5], self::NO_NAME],
            'name of 151 characters' => [[...self::VALID, 'name' => str_repeat('a', 151)], self::LONG_NAME],
            'unit null' => [[...self::VALID, 'default_unit_id' => null], self::NO_UNIT],
            'unit as text' => [[...self::VALID, 'default_unit_id' => '3'], self::NO_UNIT],
            'unit empty' => [[...self::VALID, 'default_unit_id' => ''], self::NO_UNIT],
            'unit with decimals' => [[...self::VALID, 'default_unit_id' => 3.5], self::NO_UNIT],
            'unit true' => [[...self::VALID, 'default_unit_id' => true], self::NO_UNIT],
        ];
    }

    public function testUpdateReturnsOnlyWhatArrived(): void
    {
        $input = ProductInput::forUpdate(['name' => ' Otro ', 'is_active' => false, 'otro' => 'x']);

        self::assertSame(['name' => 'Otro', 'is_active' => false], $input->values);
        self::assertSame([], $input->errors);
    }

    /**
     * @param array<string, string> $errors
     */
    #[DataProvider('invalidForUpdate')]
    public function testInvalidForUpdate(string $field, mixed $value, array $errors): void
    {
        $input = ProductInput::forUpdate([$field => $value]);

        self::assertSame($errors, $input->errors);
        self::assertSame([], $input->values);
    }

    /**
     * @return array<string, array{string, mixed, array<string, string>}>
     */
    public static function invalidForUpdate(): array
    {
        return [
            'name null' => ['name', null, self::NO_NAME],
            'unit null' => ['default_unit_id', null, self::NO_UNIT],
            'is_active null' => ['is_active', null, self::NO_ACTIVE],
            'is_active as number' => ['is_active', 1, self::NO_ACTIVE],
            'is_active as text' => ['is_active', 'true', self::NO_ACTIVE],
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('nothingToChange')]
    public function testNothingToChange(array $data): void
    {
        try {
            ProductInput::forUpdate($data);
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
        return ['empty' => [[]], 'only unknown fields' => [['otro' => 'x', 'unit' => ['id' => 3]]]];
    }
}
