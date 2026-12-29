<?php

// Comprueba qué datos de una unidad se aceptan y qué mensaje lleva cada error.

declare(strict_types=1);

namespace App\Tests\Unit\Catalogs;

use App\Catalogs\UnitInput;
use App\Http\ApiError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UnitInputTest extends TestCase
{
    private const VALID = ['name' => 'Kilogramo', 'symbol' => 'kg', 'allows_decimals' => true];

    private const NO_NAME = ['name' => 'Escriba el nombre.'];
    private const LONG_NAME = ['name' => 'El nombre es muy largo. Use hasta 50 caracteres.'];
    private const NO_SYMBOL = ['symbol' => 'Escriba la abreviatura.'];
    private const LONG_SYMBOL = ['symbol' => 'La abreviatura es muy larga. Use hasta 10 caracteres.'];
    private const NO_DECIMALS = ['allows_decimals' => 'Indique si la unidad acepta decimales.'];
    private const NO_ACTIVE = ['is_active' => 'Indique si la unidad está activa.'];

    public function testCreateTrimsAndIgnoresOtherFields(): void
    {
        $input = UnitInput::forCreate([
            'name' => '  Kilogramo ',
            'symbol' => ' kg  ',
            'allows_decimals' => false,
            'is_active' => false,
            'otro' => 'x',
        ]);

        self::assertSame(['name' => 'Kilogramo', 'symbol' => 'kg', 'allows_decimals' => false], $input->values);
        self::assertSame([], $input->errors);
    }

    public function testLongestTextsFit(): void
    {
        // En caracteres y no en bytes: una letra con tilde ocupa dos.
        $texts = ['name' => str_repeat('á', 50), 'symbol' => str_repeat('é', 10)];

        $input = UnitInput::forCreate([...self::VALID, ...$texts]);

        self::assertSame([...self::VALID, ...$texts], $input->values);
        self::assertSame([], $input->errors);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $errors
     */
    #[DataProvider('invalidForCreate')]
    public function testInvalidForCreate(array $data, array $errors): void
    {
        $input = UnitInput::forCreate($data);

        self::assertSame($errors, $input->errors);
        // Los demás siguen disponibles, para buscar repetidos en ellos.
        self::assertSame(array_diff_key(self::VALID, $errors), $input->values);
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, string>}>
     */
    public static function invalidForCreate(): array
    {
        $all = [...self::NO_NAME, ...self::NO_SYMBOL, ...self::NO_DECIMALS];

        return [
            'without data' => [[], $all],
            'null' => [['name' => null, 'symbol' => null, 'allows_decimals' => null], $all],
            'only spaces' => [[...self::VALID, 'name' => ' ', 'symbol' => ' '], [...self::NO_NAME, ...self::NO_SYMBOL]],
            'not text' => [[...self::VALID, 'name' => 5, 'symbol' => true], [...self::NO_NAME, ...self::NO_SYMBOL]],
            'name of 51 characters' => [[...self::VALID, 'name' => str_repeat('a', 51)], self::LONG_NAME],
            'symbol of 11 characters' => [[...self::VALID, 'symbol' => str_repeat('a', 11)], self::LONG_SYMBOL],
            'allows_decimals as number' => [[...self::VALID, 'allows_decimals' => 1], self::NO_DECIMALS],
            'allows_decimals as text' => [[...self::VALID, 'allows_decimals' => 'true'], self::NO_DECIMALS],
        ];
    }

    public function testUpdateReturnsOnlyWhatArrived(): void
    {
        $input = UnitInput::forUpdate(['symbol' => ' g ', 'is_active' => false, 'otro' => 'x']);

        self::assertSame(['symbol' => 'g', 'is_active' => false], $input->values);
        self::assertSame([], $input->errors);
    }

    /**
     * @param array<string, string> $errors
     */
    #[DataProvider('invalidForUpdate')]
    public function testInvalidForUpdate(string $field, mixed $value, array $errors): void
    {
        $input = UnitInput::forUpdate([$field => $value]);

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
            'name empty' => ['name', '', self::NO_NAME],
            'symbol null' => ['symbol', null, self::NO_SYMBOL],
            'allows_decimals null' => ['allows_decimals', null, self::NO_DECIMALS],
            'is_active null' => ['is_active', null, self::NO_ACTIVE],
            'is_active as number' => ['is_active', 0, self::NO_ACTIVE],
            'is_active as text' => ['is_active', 'false', self::NO_ACTIVE],
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('nothingToChange')]
    public function testNothingToChange(array $data): void
    {
        try {
            UnitInput::forUpdate($data);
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
        return ['empty' => [[]], 'only unknown fields' => [['otro' => 'x', 'product_count' => 3]]];
    }
}
