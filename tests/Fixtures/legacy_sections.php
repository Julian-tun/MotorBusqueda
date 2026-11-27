<?php

// Copia LITERAL de las funciones de legacy/procesar_articulo.php, usada solo por los tests
// de caracterización para comprobar que la nueva implementación produce el mismo contexto
// (y por tanto el mismo paperId legado). No modificar.

namespace Tests\Fixtures\Legacy;

function normalizarTextoPdf($text) {
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = preg_replace('/[ \t]+/u', ' ', $text);
    $text = preg_replace('/\n{3,}/u', "\n\n", $text);
    $text = preg_replace('/\s+([,.;:!?])/u', '$1', $text);
    return trim($text);
}

function recortarDesdeReferencias($text) {
    $len = mb_strlen($text, 'UTF-8');
    $inicioBusqueda = (int)($len * 0.45);
    $parteFinal = mb_substr($text, $inicioBusqueda, null, 'UTF-8');

    if (preg_match('/(?:^|\n)\s*(?:\d+\.?\s*)?(referencias|references|bibliograf[ií]a|literatura citada)\s*(?:\n|$)/iu', $parteFinal, $m, PREG_OFFSET_CAPTURE)) {
        return trim(mb_substr($text, 0, $inicioBusqueda + $m[0][1], 'UTF-8'));
    }

    return $text;
}

function limitarTexto($text, $maxChars) {
    $text = trim($text);
    if (mb_strlen($text, 'UTF-8') <= $maxChars) {
        return $text;
    }

    $cut = mb_substr($text, 0, $maxChars, 'UTF-8');
    $lastDot = max(
        mb_strrpos($cut, '.', 0, 'UTF-8') ?: 0,
        mb_strrpos($cut, "\n", 0, 'UTF-8') ?: 0
    );

    if ($lastDot > (int)($maxChars * 0.65)) {
        $cut = mb_substr($cut, 0, $lastDot + 1, 'UTF-8');
    }

    return trim($cut);
}

function encontrarSeccion($text, array $startPatterns, array $headingPatterns, $maxChars) {
    $startPos = null;
    $startLen = 0;

    foreach ($startPatterns as $pattern) {
        if (preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE)) {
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
        $tail = substr($text, $searchFrom);
        if (preg_match($pattern, $tail, $m, PREG_OFFSET_CAPTURE)) {
            $candidate = $searchFrom + $m[0][1];
            if ($endPos === null || $candidate < $endPos) {
                $endPos = $candidate;
            }
        }
    }

    $section = $endPos !== null
        ? substr($text, $contentStart, $endPos - $contentStart)
        : substr($text, $contentStart);

    $section = normalizarTextoPdf($section);
    return limitarTexto($section, $maxChars);
}

function construirContextoImportante($text, $abstract, array $config) {
    $text = normalizarTextoPdf($text);
    $text = recortarDesdeReferencias($text);

    $maxTotal = (int)($config['pdf_context_chars'] ?? 22000);
    $maxPorSeccion = (int)($config['pdf_section_chars'] ?? 3500);

    $headingPatterns = [
        '/(?:^|\n)\s*(?:\d+(?:\.\d+)*\.?\s*)?(resumen|abstract)\s*(?:\n|:)/iu',
        '/(?:^|\n)\s*(?:\d+(?:\.\d+)*\.?\s*)?(introducci[oó]n|introduction)\s*(?:\n|:)/iu',
        '/(?:^|\n)\s*(?:\d+(?:\.\d+)*\.?\s*)?(marco te[oó]rico|related work|antecedentes)\s*(?:\n|:)/iu',
        '/(?:^|\n)\s*(?:\d+(?:\.\d+)*\.?\s*)?(metodolog[ií]a|materiales y m[eé]todos|m[eé]todo|methods?|methodology)\s*(?:\n|:)/iu',
        '/(?:^|\n)\s*(?:\d+(?:\.\d+)*\.?\s*)?(resultados|results|hallazgos|findings)\s*(?:\n|:)/iu',
        '/(?:^|\n)\s*(?:\d+(?:\.\d+)*\.?\s*)?(discusi[oó]n|discussion)\s*(?:\n|:)/iu',
        '/(?:^|\n)\s*(?:\d+(?:\.\d+)*\.?\s*)?(conclusiones?|conclusions?|conclusi[oó]n)\s*(?:\n|:)/iu',
        '/(?:^|\n)\s*(?:\d+(?:\.\d+)*\.?\s*)?(referencias|references|bibliograf[ií]a)\s*(?:\n|:)/iu'
    ];

    $sections = [];

    $definitions = [
        'Resumen/Abstract del PDF' => ['/(?:^|\n)\s*(?:\d+(?:\.\d+)*\.?\s*)?(resumen|abstract)\s*(?:\n|:)/iu'],
        'Introducción' => ['/(?:^|\n)\s*(?:\d+(?:\.\d+)*\.?\s*)?(introducci[oó]n|introduction)\s*(?:\n|:)/iu'],
        'Marco teórico o antecedentes' => ['/(?:^|\n)\s*(?:\d+(?:\.\d+)*\.?\s*)?(marco te[oó]rico|related work|antecedentes)\s*(?:\n|:)/iu'],
        'Metodología' => ['/(?:^|\n)\s*(?:\d+(?:\.\d+)*\.?\s*)?(metodolog[ií]a|materiales y m[eé]todos|m[eé]todo|methods?|methodology)\s*(?:\n|:)/iu'],
        'Resultados' => ['/(?:^|\n)\s*(?:\d+(?:\.\d+)*\.?\s*)?(resultados|results|hallazgos|findings)\s*(?:\n|:)/iu'],
        'Discusión' => ['/(?:^|\n)\s*(?:\d+(?:\.\d+)*\.?\s*)?(discusi[oó]n|discussion)\s*(?:\n|:)/iu'],
        'Conclusiones' => ['/(?:^|\n)\s*(?:\d+(?:\.\d+)*\.?\s*)?(conclusiones?|conclusions?|conclusi[oó]n)\s*(?:\n|:)/iu'],
    ];

    foreach ($definitions as $label => $patterns) {
        $sectionText = encontrarSeccion($text, $patterns, $headingPatterns, $maxPorSeccion);
        if ($sectionText !== '') {
            $sections[] = "### {$label}\n" . $sectionText;
        }
    }

    $context = '';

    if (trim($abstract) !== '') {
        $context .= "### Abstract recuperado por Semantic Scholar\n" . limitarTexto($abstract, 2500) . "\n\n";
    }

    if (!empty($sections)) {
        $context .= implode("\n\n", $sections);
    }

    // Si el PDF no trae encabezados claros, o si se extrajo poco contenido,
    // se toma inicio + centro + final para cubrir la mayor parte del artículo sin leer referencias completas.
    if (mb_strlen($context, 'UTF-8') < 7000) {
        $len = mb_strlen($text, 'UTF-8');
        $chunk = (int)min(6500, max(2500, $maxTotal / 3));
        $inicio = limitarTexto(mb_substr($text, 0, $chunk, 'UTF-8'), $chunk);
        $medioStart = max(0, (int)(($len - $chunk) / 2));
        $medio = limitarTexto(mb_substr($text, $medioStart, $chunk, 'UTF-8'), $chunk);
        $finalStart = max(0, $len - $chunk);
        $final = limitarTexto(mb_substr($text, $finalStart, $chunk, 'UTF-8'), $chunk);

        $context .= "\n\n### Muestra complementaria del inicio del PDF\n{$inicio}";
        if ($medio !== $inicio) {
            $context .= "\n\n### Muestra complementaria de la parte media del PDF\n{$medio}";
        }
        if ($final !== $inicio && $final !== $medio) {
            $context .= "\n\n### Muestra complementaria de la parte final del PDF\n{$final}";
        }
    }

    return limitarTexto($context, $maxTotal);
}

