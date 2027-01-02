<?php

// Revisa el motivo de un cambio, que queda en el historial de la producción.

declare(strict_types=1);

namespace App\Productions;

use App\Http\ApiError;

/**
 * Las reglas y los mensajes están en docs/api/producciones.md.
 */
final class ChangeReason
{
    private const MAX_LENGTH = 500;

    /**
     * @param array<string, mixed> $input Los datos del pedido; solo lee reason.
     * @return string El motivo, sin espacios alrededor.
     * @throws ApiError 422 si falta o es muy largo.
     */
    public static function fromInput(array $input): string
    {
        $value = $input['reason'] ?? null;
        // Un valor que no es texto se trata como si faltara.
        $reason = is_string($value) ? trim($value) : '';

        $error = match (true) {
            $reason === '' => 'Escriba el motivo.',
            mb_strlen($reason, 'UTF-8') > self::MAX_LENGTH => 'El motivo es muy largo. Use hasta 500 caracteres.',
            default => null,
        };

        if ($error !== null) {
            throw ApiError::validationFailed(['reason' => $error]);
        }

        return $reason;
    }
}
