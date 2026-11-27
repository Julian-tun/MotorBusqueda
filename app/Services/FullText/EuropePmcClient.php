<?php

namespace App\Services\FullText;

use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Http\Client\Factory as Http;
use Throwable;

/**
 * Texto completo de artículos de acceso abierto desde Europe PMC (JATS XML).
 *
 * Muchas editoriales (MDPI, Elsevier OA, BMC, NEJM…) bloquean la descarga automatizada de
 * sus PDF, pero el mismo artículo está depositado en PubMed Central; Europe PMC entrega su
 * texto completo sin restricciones ni JavaScript.
 */
final class EuropePmcClient
{
    private const BASE = 'https://www.ebi.ac.uk/europepmc/webservices/rest';

    public function __construct(private readonly Http $http) {}

    /**
     * Busca el PMCID de un DOI. Devuelve null si no está en PMC.
     */
    public function pmcidForDoi(string $doi, int $timeout = 10): ?string
    {
        if (trim($doi) === '') {
            return null;
        }

        try {
            $response = $this->http
                ->acceptJson()
                ->withUserAgent((string) config('codice.http.user_agent'))
                ->connectTimeout(min(8, $timeout))
                ->timeout($timeout)
                ->get(self::BASE.'/search', [
                    'query' => 'DOI:"'.strtolower(trim($doi)).'"',
                    'format' => 'json',
                    'resultType' => 'lite',
                ]);
        } catch (Throwable) {
            return null;
        }

        $pmcid = $response->successful() ? $response->json('resultList.result.0.pmcid') : null;

        return self::normalizePmcid(is_string($pmcid) ? $pmcid : '');
    }

    /**
     * Texto plano del artículo (título, abstract y cuerpo) o null si no hay texto completo.
     */
    public function fullText(string $pmcid, int $timeout = 20): ?string
    {
        $pmcid = self::normalizePmcid($pmcid);
        if ($pmcid === null) {
            return null;
        }

        try {
            $response = $this->http
                ->withUserAgent((string) config('codice.http.user_agent'))
                ->connectTimeout(min(8, $timeout))
                ->timeout($timeout)
                ->get(self::BASE."/{$pmcid}/fullTextXML");
        } catch (Throwable) {
            return null;
        }

        if (! $response->successful() || ! str_contains($response->body(), '<article')) {
            return null;
        }

        $text = self::jatsToText($response->body());

        return mb_strlen($text, 'UTF-8') >= 1500 ? $text : null;
    }

    /**
     * "PMC123", "123" o "https://www.ncbi.nlm.nih.gov/pmc/articles/123" → "PMC123".
     */
    public static function normalizePmcid(string $value): ?string
    {
        if (preg_match('/(?:PMC)?(\d{4,10})\/?$/i', trim($value), $m) !== 1) {
            return null;
        }

        return 'PMC'.$m[1];
    }

    /**
     * Convierte JATS XML a texto con los títulos de sección en su propia línea (formato que
     * espera PdfSectionExtractor). Omite tablas, figuras, fórmulas y la bibliografía.
     */
    public static function jatsToText(string $xml): string
    {
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        // Sin LIBXML_NOENT ni carga de DTD externos: no se resuelven entidades (XXE).
        $loaded = $doc->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            return '';
        }

        $parts = [];

        foreach (['article-title', 'abstract', 'body'] as $tag) {
            $node = $doc->getElementsByTagName($tag)->item(0);
            if ($node === null) {
                continue;
            }

            if ($tag === 'abstract') {
                $parts[] = "Abstract\n".trim(self::walk($node));
            } elseif ($tag === 'article-title') {
                $parts[] = trim((string) $node->textContent);
            } else {
                $parts[] = self::walk($node);
            }
        }

        $text = implode("\n\n", $parts);
        $text = (string) preg_replace("/[ \t]+/u", ' ', $text);
        $text = (string) preg_replace("/ *\n */u", "\n", $text);

        return trim((string) preg_replace("/\n{3,}/u", "\n\n", $text));
    }

    private static function walk(DOMNode $node): string
    {
        $out = '';

        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
                $out .= $child->textContent;

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $out .= match ($child->tagName) {
                'table-wrap', 'fig', 'disp-formula', 'ref-list', 'fn-group', 'supplementary-material', 'graphic', 'media' => '',
                'title' => "\n\n".trim((string) $child->textContent)."\n",
                'p', 'list-item' => trim(self::walk($child))."\n",
                'sec', 'list' => "\n".self::walk($child)."\n",
                default => self::walk($child),
            };
        }

        return $out;
    }
}
