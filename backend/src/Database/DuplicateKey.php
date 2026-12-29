<?php

// Dice qué índice único rechazó un valor repetido.

declare(strict_types=1);

namespace App\Database;

use PDOException;

/**
 * Sirve cuando una tabla tiene varios índices únicos y hay que saber cuál campo
 * marcar.
 */
final class DuplicateKey
{
    /** Código de MySQL y MariaDB para un valor repetido en un índice único. */
    private const ERROR_CODE = 1062;

    /**
     * MariaDB termina el mensaje con 'uq_units_name' y MySQL 8, con
     * 'units.uq_units_name'.
     *
     * Solo se mira el final, porque antes va el valor repetido, que lo escribe
     * la persona y puede parecerse al nombre de un índice. Tampoco se busca «for
     * key»: el servidor puede estar configurado en otro idioma.
     *
     * @return string|null El nombre del índice, sin la tabla; null si el error
     *     es otro.
     */
    public static function indexName(PDOException $error): ?string
    {
        if (($error->errorInfo[1] ?? null) !== self::ERROR_CODE) {
            return null;
        }

        $found = preg_match("/'(?:[^'.]+\.)?([^'.]+)'$/D", $error->getMessage(), $matches);

        return $found === 1 ? $matches[1] : null;
    }
}
