<?php

// Comprueba qué datos de una sección se aceptan y qué mensaje lleva cada error.

declare(strict_types=1);

namespace App\Tests\Unit\Catalogs;

use App\Catalogs\SectionInput;
use App\Http\ApiError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SectionInputTest extends TestCase
{
    /** 2027-01-15 08:00:00 UTC: el último curso lectivo que se acepta es 2028. */
    private const NOW = 1_800_000_000;

    private const BAD_NAME = ['name' => 'Escriba el nivel y el número, como 10-3.'];
    private const NO_YEAR = ['school_year' => 'Escriba el curso lectivo.'];
    private const BAD_YEAR = ['school_year' => 'Use un año desde 2026 hasta el año siguiente al actual.'];
    private const NO_ACTIVE = ['is_active' => 'Indique si la sección está activa.'];

    #[DataProvider('validNames')]
    public function testValidNames(string $name, string $expected): void
    {
        $input = SectionInput::forCreate(
            ['name' => $name, 'school_year' => 2027, 'is_active' => false, 'otro' => 'x'],
            self::NOW,
        );

        self::assertSame(['name' => $expected, 'school_year' => 2027], $input->values);
        self::assertSame([], $input->errors);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function validNames(): array
    {
        return [
            'first' => ['10-1', '10-1'],
            'last' => ['12-99', '12-99'],
            'spaces around' => [' 10-3 ', '10-3'],
            // Se quita como cualquier espacio: nunca llega a guardarse.
            'line break at the end' => ["10-3\n", '10-3'],
        ];
    }

    #[DataProvider('invalidNames')]
    public function testInvalidNames(mixed $name): void
    {
        $onCreate = SectionInput::forCreate(['name' => $name, 'school_year' => 2027], self::NOW);
        $onUpdate = SectionInput::forUpdate(['name' => $name]);

        self::assertSame(self::BAD_NAME, $onCreate->errors);
        self::assertSame(['school_year' => 2027], $onCreate->values);
        self::assertSame(self::BAD_NAME, $onUpdate->errors);
        self::assertSame([], $onUpdate->values);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidNames(): array
    {
        return [
            'level below' => ['9-1'],
            'level above' => ['13-1'],
            'number 0' => ['10-0'],
            'leading zero' => ['10-03'],
            'number of three digits' => ['10-100'],
            'only level' => ['10'],
            'without number' => ['10-'],
            'spaces inside' => ['10 - 3'],
            'letter at the end' => ['10-3a'],
            'line break inside' => ["10-\n3"],
            'two lines' => ["10-3\n10-4"],
            'number' => [103],
            'empty' => [''],
            'null' => [null],
        ];
    }

    #[DataProvider('validYears')]
    public function testValidYears(int $year): void
    {
        $input = SectionInput::forCreate(['name' => '10-1', 'school_year' => $year], self::NOW);

        self::assertSame($year, $input->values['school_year']);
        self::assertSame([], $input->errors);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function validYears(): array
    {
        return ['first' => [2026], 'last' => [2028]];
    }

    /**
     * @param array<string, mixed> $year
     * @param array<string, string> $errors
     */
    #[DataProvider('invalidYears')]
    public function testInvalidYears(array $year, array $errors): void
    {
        $input = SectionInput::forCreate(['name' => '10-1', ...$year], self::NOW);

        self::assertSame($errors, $input->errors);
        self::assertSame(['name' => '10-1'], $input->values);
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, string>}>
     */
    public static function invalidYears(): array
    {
        return [
            'missing' => [[], self::NO_YEAR],
            'null' => [['school_year' => null], self::NO_YEAR],
            'empty' => [['school_year' => ''], self::NO_YEAR],
            'before the first' => [['school_year' => 2025], self::BAD_YEAR],
            'after the last' => [['school_year' => 2029], self::BAD_YEAR],
            'as text' => [['school_year' => '2027'], self::BAD_YEAR],
            'with decimals' => [['school_year' => 2027.5], self::BAD_YEAR],
            'true' => [['school_year' => true], self::BAD_YEAR],
        ];
    }

    /**
     * El año cambia a la medianoche de Costa Rica, que son las 6 a. m. en UTC.
     */
    #[DataProvider('newYear')]
    public function testLastYearUsesCostaRicaTime(string $time, int $last): void
    {
        $now = strtotime($time);

        $accepted = SectionInput::forCreate(['name' => '10-1', 'school_year' => $last], $now);
        $rejected = SectionInput::forCreate(['name' => '10-1', 'school_year' => $last + 1], $now);

        self::assertSame([], $accepted->errors);
        self::assertSame(self::BAD_YEAR, $rejected->errors);
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function newYear(): array
    {
        return [
            'still 2026' => ['2027-01-01 05:59:59 UTC', 2027],
            'already 2027' => ['2027-01-01 06:00:00 UTC', 2028],
        ];
    }

    public function testUpdateIgnoresSchoolYear(): void
    {
        $input = SectionInput::forUpdate(['name' => '11-2', 'school_year' => 'x', 'is_active' => false]);

        self::assertSame(['name' => '11-2', 'is_active' => false], $input->values);
        self::assertSame([], $input->errors);
    }

    #[DataProvider('invalidStates')]
    public function testInvalidStateOnUpdate(mixed $isActive): void
    {
        self::assertSame(self::NO_ACTIVE, SectionInput::forUpdate(['is_active' => $isActive])->errors);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidStates(): array
    {
        return ['null' => [null], 'number' => [1], 'text' => ['true']];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('nothingToChange')]
    public function testNothingToChange(array $data): void
    {
        try {
            SectionInput::forUpdate($data);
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
        return [
            'empty' => [[]],
            'only unknown fields' => [['otro' => 'x']],
            'only school_year' => [['school_year' => 2027]],
        ];
    }
}
