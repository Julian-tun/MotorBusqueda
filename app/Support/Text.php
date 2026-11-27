<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Utilidades de texto multibyte compartidas por toda la aplicación.
 *
 * Sustituye a limpiarTextoMongo() / normalizarTextoPdf() / limitarTexto() del código
 * legado, que estaban duplicadas en varios archivos.
 */
final class Text
{
    /**
     * Limpia texto antes de persistirlo: quita bytes nulos y caracteres de control,
     * colapsa espacios y saltos de línea excesivos y, opcionalmente, recorta.
     *
     * Equivale a limpiarTextoMongo() del legado.
     */
    public static function clean(?string $value, int $maxChars = 0): string
    {
        $value = self::toValidUtf8((string) $value);
        $value = str_replace("\0", '', $value);
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', ' ', $value) ?? $value;
        $value = preg_replace('/[ \t]+/u', ' ', $value) ?? $value;
        $value = preg_replace('/\n{4,}/u', "\n\n\n", $value) ?? $value;
        $value = trim($value);

        if ($maxChars > 0 && mb_strlen($value, 'UTF-8') > $maxChars) {
            $value = mb_substr($value, 0, $maxChars, 'UTF-8');
        }

        return $value;
    }

    /**
     * Normaliza saltos de línea y espacios del texto extraído de un PDF.
     *
     * Equivale a normalizarTextoPdf() del legado.
     */
    public static function normalize(?string $text): string
    {
        $text = self::toValidUtf8((string) $text);
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;
        $text = preg_replace('/\s+([,.;:!?])/u', '$1', $text) ?? $text;

        return trim($text);
    }

    /**
     * Recorta a $maxChars intentando terminar en un punto o salto de línea si el corte
     * natural está después del 65 % del límite.
     *
     * Equivale a limitarTexto() del legado.
     */
    public static function limit(string $text, int $maxChars): string
    {
        $text = trim($text);

        if (mb_strlen($text, 'UTF-8') <= $maxChars) {
            return $text;
        }

        $cut = mb_substr($text, 0, $maxChars, 'UTF-8');
        $lastBreak = max(
            mb_strrpos($cut, '.', 0, 'UTF-8') ?: 0,
            mb_strrpos($cut, "\n", 0, 'UTF-8') ?: 0,
        );

        if ($lastBreak > (int) ($maxChars * 0.65)) {
            $cut = mb_substr($cut, 0, $lastBreak + 1, 'UTF-8');
        }

        return trim($cut);
    }

    /**
     * Recorte simple sin buscar un final de frase.
     */
    public static function truncate(string $text, int $maxChars): string
    {
        $text = trim($text);

        return mb_strlen($text, 'UTF-8') <= $maxChars
            ? $text
            : trim(mb_substr($text, 0, $maxChars, 'UTF-8'));
    }

    /**
     * Nombre de archivo seguro (ASCII) a partir de un título.
     */
    public static function fileName(string $title, string $fallback = 'resumen'): string
    {
        $ascii = (string) Str::of(mb_substr($title, 0, 70, 'UTF-8'))->ascii();
        $safe = trim((string) preg_replace('/[^a-zA-Z0-9_\-]+/', '_', $ascii), '_');

        if ($safe === '') {
            $safe = trim((string) preg_replace('/[^a-zA-Z0-9_\-]+/', '_', $fallback), '_');
        }

        return $safe !== '' ? $safe : 'resumen';
    }

    /**
     * Garantiza UTF-8 válido: el texto de algunos PDFs trae bytes sueltos que harían
     * fallar las expresiones regulares /u y la serialización BSON/JSON.
     */
    public static function toValidUtf8(string $value): string
    {
        if ($value === '' || mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }

        return mb_convert_encoding($value, 'UTF-8', 'UTF-8');
    }
}
