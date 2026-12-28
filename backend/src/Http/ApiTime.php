<?php

// Formato de las fechas con hora en las respuestas de la API.

declare(strict_types=1);

namespace App\Http;

use DateTimeImmutable;
use DateTimeZone;

final class ApiTime
{
    /**
     * Como 2027-01-15T15:00:00Z, según docs/api/convenciones.md.
     *
     * @return string|null null si no hay fecha, como el último ingreso de quien
     *     nunca ha entrado.
     */
    public static function format(?DateTimeImmutable $time): ?string
    {
        // Se pasa a UTC para que la Z sea cierta aunque llegue en otra zona.
        return $time?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
