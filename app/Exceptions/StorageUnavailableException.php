<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * MongoDB no está disponible o la operación falló. La capa HTTP lo traduce a 503.
 */
final class StorageUnavailableException extends RuntimeException
{
    public static function because(string $operation, Throwable $previous): self
    {
        return new self("No se pudo {$operation} en MongoDB: {$previous->getMessage()}", 0, $previous);
    }
}
