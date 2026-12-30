<?php

// Persona que puede procesar una producción.

declare(strict_types=1);

namespace App\People;

/**
 * Tiene solo los campos que docs/api/producciones.md describe para una persona.
 * Todos los roles la ven: no debe llevar el correo ni el rol.
 */
final readonly class Person
{
    public function __construct(
        public int $id,
        public string $fullName,
        public bool $isActive,
    ) {
    }
}
