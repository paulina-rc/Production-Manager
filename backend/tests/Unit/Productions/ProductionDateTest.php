<?php

// Comprueba qué fechas se aceptan en una producción y qué mensaje lleva cada error.

declare(strict_types=1);

namespace App\Tests\Unit\Productions;

use App\Productions\ProductionDate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProductionDateTest extends TestCase
{
    /** Miércoles al mediodía en Costa Rica. */
    private const NOW = '2027-03-10 18:00:00 UTC';

    private const MISSING = 'Escriba la fecha.';
    private const INVALID = 'La fecha no es válida.';
    private const WEEKEND = 'La fecha debe ser de lunes a viernes.';
    private const FUTURE = 'La fecha no puede ser futura.';

    #[DataProvider('realDates')]
    public function testRealDates(string $date): void
    {
        self::assertTrue(ProductionDate::isReal($date));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function realDates(): array
    {
        return [
            'weekday' => ['2027-03-08'],
            // Los filtros de la lista los aceptan.
            'saturday' => ['2027-03-06'],
            'future' => ['2999-12-31'],
            'february 29 in a leap year' => ['2028-02-29'],
        ];
    }

    #[DataProvider('unrealDates')]
    public function testUnrealDates(string $date): void
    {
        self::assertFalse(ProductionDate::isReal($date));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unrealDates(): array
    {
        return [
            'empty' => [''],
            'february 30' => ['2027-02-30'],
            'february 29 in a common year' => ['2027-02-29'],
            'month 13' => ['2027-13-01'],
            'day zero' => ['2027-03-00'],
            'without zeros' => ['2027-3-8'],
            'day first' => ['08-03-2027'],
            'with slashes' => ['2027/03/08'],
            'with time' => ['2027-03-08 10:00:00'],
            'line break at the end' => ["2027-03-08\n"],
            'space before' => [' 2027-03-08'],
            'word' => ['today'],
        ];
    }

    #[DataProvider('checkedValues')]
    public function testCheck(mixed $value, ?string $error): void
    {
        self::assertSame($error, ProductionDate::check($value, strtotime(self::NOW)));
    }

    /**
     * @return array<string, array{mixed, string|null}>
     */
    public static function checkedValues(): array
    {
        return [
            'null' => [null, self::MISSING],
            'empty' => ['', self::MISSING],
            'number' => [20270308, self::INVALID],
            'true' => [true, self::INVALID],
            'list' => [['2027-03-08'], self::INVALID],
            'only spaces' => ['  ', self::INVALID],
            'february 30' => ['2027-02-30', self::INVALID],
            'line break at the end' => ["2027-03-08\n", self::INVALID],
            'friday' => ['2027-03-05', null],
            'saturday' => ['2027-03-06', self::WEEKEND],
            'sunday' => ['2027-03-07', self::WEEKEND],
            'monday' => ['2027-03-08', null],
            'yesterday' => ['2027-03-09', null],
            'today' => ['2027-03-10', null],
            'tomorrow' => ['2027-03-11', self::FUTURE],
            // Cumple los dos casos: gana el primero de la tabla.
            'future saturday' => ['2027-03-13', self::WEEKEND],
        ];
    }

    /**
     * El día cambia a la medianoche de Costa Rica, que son las 6 a. m. en UTC.
     */
    #[DataProvider('midnight')]
    public function testTodayUsesCostaRicaTime(string $time, ?string $error): void
    {
        self::assertSame($error, ProductionDate::check('2027-03-10', strtotime($time)));
    }

    /**
     * @return array<string, array{string, string|null}>
     */
    public static function midnight(): array
    {
        return [
            'still the day before' => ['2027-03-10 05:59:59 UTC', self::FUTURE],
            'already that day' => ['2027-03-10 06:00:00 UTC', null],
        ];
    }

    public function testFebruary29(): void
    {
        $now = strtotime('2028-03-01 18:00:00 UTC');

        self::assertNull(ProductionDate::check('2028-02-29', $now));
        self::assertSame(self::INVALID, ProductionDate::check('2027-02-29', $now));
    }
}
