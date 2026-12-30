<?php

// Sección de un curso lectivo.

declare(strict_types=1);

namespace App\Catalogs;

use DateTimeImmutable;

/**
 * Tiene los campos que docs/api/catalogos.md describe para una sección.
 */
final readonly class Section
{
    /**
     * @param string $name Nombre libre, como 10-3 o 7-A.
     * @param int|null $productionCount Las producciones que la usan; null si viene de
     *     SectionRepository::lock(), que no las cuenta.
     * @param DateTimeImmutable $createdAt En UTC.
     */
    public function __construct(
        public int $id,
        public string $name,
        public int $schoolYear,
        public bool $isActive,
        public ?int $productionCount,
        public DateTimeImmutable $createdAt,
    ) {
    }
}
