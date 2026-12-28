<?php

// Patrón de LIKE para buscar un texto en cualquier parte de una columna.

declare(strict_types=1);

namespace App\Database;

final class LikePattern
{
    /**
     * Escapa % y _ para que se busquen como texto, no como comodines. La
     * consulta debe decir con qué se escaparon: LIKE ? ESCAPE '!'.
     */
    public static function contains(string $text): string
    {
        return '%' . strtr($text, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }
}
