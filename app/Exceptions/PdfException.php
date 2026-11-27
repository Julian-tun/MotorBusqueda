<?php

namespace App\Exceptions;

/**
 * Fallo al descargar o leer un PDF. 502 si no se pudo obtener; 422 si no tiene texto legible.
 */
final class PdfException extends ExternalServiceException
{
    public static function unreadable(string $message, ?string $details = null): self
    {
        return new self($message, 422, $details);
    }
}
