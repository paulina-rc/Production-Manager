<?php

// Revisa la fecha de una producción.

declare(strict_types=1);

namespace App\Productions;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Las reglas y los mensajes están en docs/api/producciones.md.
 *
 * Va aparte de ProductionInput porque los filtros de la lista también revisan
 * fechas con isReal(), pero aceptan fines de semana y días futuros.
 */
final class ProductionDate
{
    /** Número del viernes en ISO 8601, donde el lunes es 1. */
    private const FRIDAY = 5;

    /**
     * Dice si es un día que existe, escrito exactamente como YYYY-MM-DD.
     */
    public static function isReal(string $date): bool
    {
        // Sin la D, $ aceptaría un salto de línea al final.
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts) !== 1) {
            return false;
        }

        // DateTimeImmutable convertiría 2027-02-30 en 2 de marzo.
        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    /**
     * @param int $now Hora actual en segundos; de ella sale el día de hoy.
     * @return string|null El primer mensaje que corresponde, o null si sirve.
     */
    public static function check(mixed $value, int $now): ?string
    {
        return match (true) {
            $value === null, $value === '' => 'Escriba la fecha.',
            !is_string($value), !self::isReal($value) => 'La fecha no es válida.',
            self::isWeekend($value) => 'La fecha debe ser de lunes a viernes.',
            // En YYYY-MM-DD, el orden del texto es el de las fechas.
            strcmp($value, self::today($now)) > 0 => 'La fecha no puede ser futura.',
            default => null,
        };
    }

    private static function isWeekend(string $date): bool
    {
        return (int) (new DateTimeImmutable($date, new DateTimeZone('UTC')))->format('N') > self::FRIDAY;
    }

    /**
     * El día de hoy en Costa Rica: con UTC, cambiaría seis horas antes.
     */
    private static function today(int $now): string
    {
        return (new DateTimeImmutable("@{$now}"))
            ->setTimezone(new DateTimeZone('America/Costa_Rica'))
            ->format('Y-m-d');
    }
}
