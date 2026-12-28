<?php

// Unidad en que se mide lo producido.

declare(strict_types=1);

namespace App\Catalogs;

use DateTimeImmutable;

/**
 * Tiene los campos que docs/api/catalogos.md describe para una unidad.
 */
final readonly class Unit
{
    /**
     * @param int $productCount Los productos que la tienen como unidad habitual,
     *     activos e inactivos.
     * @param DateTimeImmutable $createdAt En UTC.
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $symbol,
        public bool $allowsDecimals,
        public bool $isActive,
        public int $productCount,
        public DateTimeImmutable $createdAt,
    ) {
    }
}
