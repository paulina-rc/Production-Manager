<?php

// Producción registrada, con los nombres de lo que usa.

declare(strict_types=1);

namespace App\Productions;

use DateTimeImmutable;

/**
 * Tiene los campos que docs/api/producciones.md describe para una producción,
 * menos can_edit: ese depende de quién la pide y no de la producción.
 */
final readonly class Production
{
    /**
     * @param string $productionDate YYYY-MM-DD. Es texto porque es solo un día:
     *     con hora, podría cambiar al pasarlo de zona.
     * @param array{id: int, name: string} $product
     * @param array{id: int, name: string, school_year: int} $section
     * @param string $quantity Con punto y dos decimales; no es float para no
     *     perder el valor exacto.
     * @param array{id: int, name: string, symbol: string, allows_decimals: bool} $unit
     * @param array{id: int, full_name: string} $registeredBy
     * @param array{id: int, full_name: string} $processedBy
     * @param string $status registered, edited o voided.
     * @param DateTimeImmutable|null $voidedAt En UTC; null si no está anulada,
     *     igual que los dos siguientes.
     * @param array{id: int, full_name: string}|null $voidedBy
     * @param DateTimeImmutable $createdAt En UTC.
     * @param DateTimeImmutable $updatedAt En UTC.
     */
    public function __construct(
        public int $id,
        public string $code,
        public string $productionDate,
        public array $product,
        public array $section,
        public string $quantity,
        public array $unit,
        public string $rawMaterials,
        public array $registeredBy,
        public array $processedBy,
        public string $status,
        public ?DateTimeImmutable $voidedAt,
        public ?array $voidedBy,
        public ?string $voidReason,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    public function isVoided(): bool
    {
        return $this->voidedAt !== null;
    }
}
