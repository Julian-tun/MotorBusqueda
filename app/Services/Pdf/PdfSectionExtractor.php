<?php

namespace App\Services\Pdf;

use App\Support\Text;

/**
 * Selecciona las secciones importantes de un artículo para enviarlas a la IA.
 *
 * Implementación ÚNICA (hallazgo B2) de construirContextoImportante(), encontrarSeccion() y
 * recortarDesdeReferencias(), que estaban duplicadas en procesar_articulo.php y
 * procesar_pdf.php.
 *
 * IMPORTANTE: el resultado debe ser idéntico byte a byte al del legado, porque el id
 * `pdf_upload_sections_v1_<md5(título|contexto)>` de los resúmenes ya guardados se calcula
 * a partir de él. Los tests de caracterización protegen este comportamiento.
 */
final class PdfSectionExtractor
{
    private const HEADING_PREFIX = '/(?:^|\n)\s*(?:\d+(?:\.\d+)*\.?\s*)?';

    private const HEADING_SUFFIX = '\s*(?:\n|:)/iu';

    /** @var array<string, string> etiqueta → alternativas del encabezado */
    private const SECTIONS = [
        'Resumen/Abstract del PDF' => 'resumen|abstract',
        'Introducción' => 'introducci[oó]n|introduction',
        'Marco teórico o antecedentes' => 'marco te[oó]rico|related work|antecedentes',
        'Metodología' => 'metodolog[ií]a|materiales y m[eé]todos|m[eé]todo|methods?|methodology',
        'Resultados' => 'resultados|results|hallazgos|findings',
        'Discusión' => 'discusi[oó]n|discussion',
        'Conclusiones' => 'conclusiones?|conclusions?|conclusi[oó]n',
    ];

    private const REFERENCES = 'referencias|references|bibliograf[ií]a';

    /**
     * Construye el contexto (máx. 22 000 caracteres) a partir del texto completo.
     *
     * @param  string  $abstract  abstract de la fuente de búsqueda ('' para PDFs subidos)
     */
    public function buildContext(string $text, string $abstract = ''): string
    {
        $text = Text::normalize($text);
        $text = $this->cutReferences($text);

        $maxTotal = (int) config('codice.pdf.context_chars', 22000);
        $maxPerSection = (int) config('codice.pdf.section_chars', 3500);
        $minContext = (int) config('codice.pdf.min_context_chars', 7000);

        $headings = array_map(
            fn (string $alt) => self::HEADING_PREFIX.'('.$alt.')'.self::HEADING_SUFFIX,
            [...array_values(self::SECTIONS), self::REFERENCES],
        );

        $sections = [];
        foreach (self::SECTIONS as $label => $alternatives) {
            $start = self::HEADING_PREFIX.'('.$alternatives.')'.self::HEADING_SUFFIX;
            $section = $this->findSection($text, [$start], $headings, $maxPerSection);

            if ($section !== '') {
                $sections[] = "### {$label}\n".$section;
            }
        }

        $context = '';

        if (trim($abstract) !== '') {
            $context .= "### Abstract recuperado por Semantic Scholar\n".Text::limit($abstract, 2500)."\n\n";
        }

        if ($sections !== []) {
            $context .= implode("\n\n", $sections);
        }

        // Sin encabezados claros o con poco contenido: muestra de inicio, centro y final.
        if (mb_strlen($context, 'UTF-8') < $minContext) {
            $len = mb_strlen($text, 'UTF-8');
            $chunk = (int) min(6500, max(2500, $maxTotal / 3));

            $begin = Text::limit(mb_substr($text, 0, $chunk, 'UTF-8'), $chunk);
            $middle = Text::limit(mb_substr($text, max(0, (int) (($len - $chunk) / 2)), $chunk, 'UTF-8'), $chunk);
            $end = Text::limit(mb_substr($text, max(0, $len - $chunk), $chunk, 'UTF-8'), $chunk);

            $context .= "\n\n### Muestra complementaria del inicio del PDF\n{$begin}";
            if ($middle !== $begin) {
                $context .= "\n\n### Muestra complementaria de la parte media del PDF\n{$middle}";
            }
            if ($end !== $begin && $end !== $middle) {
                $context .= "\n\n### Muestra complementaria de la parte final del PDF\n{$end}";
            }
        }

        return Text::limit($context, $maxTotal);
    }

    /**
     * Elimina la bibliografía si su encabezado aparece después del 45 % del texto.
     */
    public function cutReferences(string $text): string
    {
        $len = mb_strlen($text, 'UTF-8');
        $searchFrom = (int) ($len * 0.45);
        $tail = mb_substr($text, $searchFrom, null, 'UTF-8');

        // Nota: el offset de preg es en bytes y se suma a una posición en caracteres; se
        // conserva tal cual porque así lo hace el legado (afecta al id de compatibilidad).
        if (preg_match('/(?:^|\n)\s*(?:\d+\.?\s*)?(referencias|references|bibliograf[ií]a|literatura citada)\s*(?:\n|$)/iu', $tail, $m, PREG_OFFSET_CAPTURE) === 1) {
            return trim(mb_substr($text, 0, $searchFrom + $m[0][1], 'UTF-8'));
        }

        return $text;
    }

    /**
     * @param  list<string>  $startPatterns
     * @param  list<string>  $headingPatterns
     */
    private function findSection(string $text, array $startPatterns, array $headingPatterns, int $maxChars): string
    {
        $startPos = null;
        $startLen = 0;

        foreach ($startPatterns as $pattern) {
            if (preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE) === 1) {
                $pos = $m[0][1];
                if ($startPos === null || $pos < $startPos) {
                    $startPos = $pos;
                    $startLen = strlen($m[0][0]);
                }
            }
        }

        if ($startPos === null) {
            return '';
        }

        $contentStart = $startPos + $startLen;
        $searchFrom = $contentStart + 200;
        $endPos = null;

        foreach ($headingPatterns as $pattern) {
            $tail = (string) substr($text, $searchFrom);
            if (preg_match($pattern, $tail, $m, PREG_OFFSET_CAPTURE) === 1) {
                $candidate = $searchFrom + $m[0][1];
                if ($endPos === null || $candidate < $endPos) {
                    $endPos = $candidate;
                }
            }
        }

        $section = $endPos !== null
            ? substr($text, $contentStart, $endPos - $contentStart)
            : substr($text, $contentStart);

        return Text::limit(Text::normalize((string) $section), $maxChars);
    }
}
