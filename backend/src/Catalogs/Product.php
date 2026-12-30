<?php

// Producto que se puede registrar, con su unidad habitual.

declare(strict_types=1);

namespace App\Catalogs;

use DateTimeImmutable;

/**
 * Tiene los campos que docs/api/catalogos.md describe para un producto. El
 * default_unit_id de la respuesta es el id de la unidad.
 */
final readonly class Product
{
    /**
     * @param array{id: int, name: string, symbol: string, allows_decimals: bool} $unit
     *     Tal como se responde. No es un Unit porque ese pide datos que aquí no
     *     van, como product_count.
     * @param int $productionCount Las producciones que lo usan.
     * @param DateTimeImmutable $createdAt En UTC.
     */
    public function __construct(
        public int $id,
        public string $name,
        public array $unit,
        public bool $isActive,
        public int $productionCount,
        public DateTimeImmutable $createdAt,
    ) {
    }
}
