<?php

namespace App\Enums;

/**
 * Valor del campo `origen` en la colección de textos (mismos literales que el legado).
 */
enum TextOrigin: string
{
    case Search = 'busqueda_articulo';
    case Upload = 'subida_pdf';
    case Unknown = 'desconocido';

    public static function fromStored(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::Unknown;
    }
}
