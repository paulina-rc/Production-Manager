<?php

// Cambio del historial de una producción: qué se hizo, quién, cuándo y por qué.

declare(strict_types=1);

namespace App\Productions;

use DateTimeImmutable;

/**
 * Tiene los campos que docs/api/producciones.md describe para el historial.
 */
final readonly class Change
{
    /**
     * @param string $action create, update o void.
     * @param array{id: int, full_name: string, role: string} $user Con el nombre
     *     y el rol que tenía en ese momento.
     * @param list<array<string, mixed>> $changes Los de ProductionChanges.
     * @param string|null $reason null si el cambio no lleva.
     * @param DateTimeImmutable $createdAt En UTC.
     */
    public function __construct(
        public int $id,
        public string $action,
        public array $user,
        public array $changes,
        public ?string $reason,
        public DateTimeImmutable $createdAt,
    ) {
    }
}
