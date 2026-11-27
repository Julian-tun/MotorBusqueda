<?php

namespace App\Support;

/**
 * Generación de identificadores de artículo (`paperId`).
 *
 * - Legado: `pdf_upload_sections_v1_<md5(título|contexto)>`, usado hoy tanto para PDFs subidos
 *   como para artículos del buscador. Los documentos existentes en MongoDB usan este formato y
 *   deben seguir encontrándose.
 * - Nuevo (corrige B1): `s2:<paperId de Semantic Scholar>` / `oa:<id de OpenAlex>`, que es
 *   estable y permite consultar la caché ANTES de descargar el PDF.
 */
final class PaperId
{
    public const LEGACY_PREFIX = 'pdf_upload_sections_v1_';

    public const MAX_LENGTH = 200;

    public static function legacy(string $title, string $context): string
    {
        return self::LEGACY_PREFIX.md5($title.'|'.$context);
    }

    /**
     * Id estable a partir del id de la fuente de búsqueda. Devuelve null si el id externo
     * no es utilizable.
     */
    public static function fromSource(string $sourceId, string $prefix = 's2'): ?string
    {
        $sourceId = trim($sourceId);

        if ($sourceId === '' || ! self::isValid($sourceId)) {
            return null;
        }

        // Si ya viene con prefijo (p. ej. "oa:W123"), se respeta.
        if (preg_match('/^[a-z0-9]{2,4}:/', $sourceId) === 1) {
            return $sourceId;
        }

        return $prefix.':'.$sourceId;
    }

    /**
     * Formato aceptado en rutas y peticiones: evita inyección de operadores de Mongo
     * (que llegarían como arrays) y caracteres de control.
     */
    public static function isValid(string $paperId): bool
    {
        return $paperId !== ''
            && strlen($paperId) <= self::MAX_LENGTH
            && preg_match('/^[A-Za-z0-9_.:\-]+$/', $paperId) === 1;
    }
}
