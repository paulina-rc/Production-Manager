<?php

// Arma el código de una producción, como PM-0007.

declare(strict_types=1);

namespace App\Productions;

/**
 * El código no se guarda: sale del id cada vez que se muestra. El motivo está en
 * docs/decisiones/0008-codigo-de-produccion.md.
 */
final class ProductionCode
{
    public static function fromId(int $id): string
    {
        return sprintf('PM-%04d', $id);
    }
}
