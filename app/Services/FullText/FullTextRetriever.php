<?php

namespace App\Services\FullText;

use App\Exceptions\PdfException;
use App\Services\Pdf\PdfDownloader;
use App\Services\Pdf\PdfTextExtractor;
use App\Services\Search\OpenAlexClient;

/**
 * Obtiene el texto completo de un artículo probando, en orden y con un presupuesto de tiempo:
 *   1. el PDF de acceso abierto indicado por el buscador y la copia de arXiv;
 *   2. la página del artículo y el DOI (se busca el PDF dentro del HTML);
 *   3. el texto completo de Europe PMC (artículos depositados en PubMed Central);
 *   4. las demás copias abiertas que conoce OpenAlex (repositorios, preprints).
 */
final class FullTextRetriever
{
    public function __construct(
        private readonly PdfDownloader $downloader,
        private readonly PdfTextExtractor $extractor,
        private readonly OpenAccessLocator $locator,
        private readonly EuropePmcClient $europePmc,
    ) {}

    /**
     * @return array{text: string, origin: string, url: string}
     *
     * @throws PdfException si ninguna fuente entrega texto legible
     */
    public function retrieve(
        string $pdfUrl = '',
        string $articleUrl = '',
        string $doi = '',
        string $arxivId = '',
        string $pmcid = '',
    ): array {
        $deadline = microtime(true) + (int) config('codice.pdf.retrieval_budget_seconds', 75);
        $doi = OpenAlexClient::stripDoi($doi);
        $errors = [];
        $tried = [];

        $primary = array_filter([
            trim($pdfUrl),
            self::arxivPdf($arxivId),
            self::isUsefulLanding($articleUrl) ? trim($articleUrl) : '',
            $doi !== '' ? 'https://doi.org/'.$doi : '',
        ]);

        if ($primary === [] && $doi === '' && trim($pmcid) === '') {
            throw new PdfException('Este resultado no tiene PDF directo ni página del artículo para buscar el PDF.', 400);
        }

        if (($found = $this->tryPdfs($primary, $deadline, $errors, $tried)) !== null) {
            return $found;
        }

        // Copias alternativas conocidas por OpenAlex (repositorios, preprints y PMCID).
        $located = self::secondsLeft($deadline, 10) >= 3
            ? $this->locator->locate($doi, self::secondsLeft($deadline, 10))
            : ['pdfUrls' => [], 'pmcid' => null];

        // Europe PMC primero: es la fuente más fiable cuando el artículo está en PubMed Central
        // (los repositorios suelen ser lentos o devolver páginas en lugar del PDF).
        $pmcid = EuropePmcClient::normalizePmcid($pmcid) ?? $located['pmcid'];
        if ($pmcid === null && $doi !== '' && self::secondsLeft($deadline, 10) >= 3) {
            $pmcid = $this->europePmc->pmcidForDoi($doi, self::secondsLeft($deadline, 10));
        }

        if ($pmcid !== null && self::secondsLeft($deadline, 40) >= 5) {
            $text = $this->europePmc->fullText($pmcid, self::secondsLeft($deadline, 40));
            if ($text !== null) {
                return ['text' => $text, 'origin' => 'europepmc', 'url' => "https://europepmc.org/article/PMC/{$pmcid}"];
            }
            $errors[] = "Europe PMC {$pmcid} => sin texto completo de acceso abierto";
        }

        if (($found = $this->tryPdfs($located['pdfUrls'], $deadline, $errors, $tried)) !== null) {
            return $found;
        }

        throw new PdfException(
            'La editorial no permite descargar el texto completo de este artículo de forma automática.',
            502,
            implode(' | ', $errors) ?: 'No hay copias de acceso abierto.',
        );
    }

    /**
     * Descarga el PDF original de acceso abierto (para guardarlo el usuario): el indicado por el
     * buscador, arXiv, la página del artículo, el DOI y las copias que conoce OpenAlex.
     *
     * @return array{binary: string, url: string}
     *
     * @throws PdfException
     */
    public function downloadPdf(string $pdfUrl = '', string $articleUrl = '', string $doi = '', string $arxivId = ''): array
    {
        $deadline = microtime(true) + (int) config('codice.pdf.retrieval_budget_seconds', 75);
        $doi = OpenAlexClient::stripDoi($doi);

        $primary = array_values(array_filter([
            trim($pdfUrl),
            self::arxivPdf($arxivId),
            self::isUsefulLanding($articleUrl) ? trim($articleUrl) : '',
            $doi !== '' ? 'https://doi.org/'.$doi : '',
        ]));

        if ($primary === []) {
            throw new PdfException('Este resultado no tiene PDF directo ni página del artículo para buscar el PDF.', 400);
        }

        try {
            return $this->downloader->downloadAny($primary, $deadline);
        } catch (PdfException $first) {
            $located = $doi !== '' && self::secondsLeft($deadline, 10) >= 3
                ? $this->locator->locate($doi, self::secondsLeft($deadline, 10))['pdfUrls']
                : [];
            $others = array_values(array_diff($located, $primary));

            if ($others === []) {
                throw new PdfException(self::BLOCKED_PDF, 502, $first->details);
            }

            try {
                return $this->downloader->downloadAny($others, $deadline);
            } catch (PdfException $second) {
                throw new PdfException(self::BLOCKED_PDF, 502, $first->details.' | '.$second->details);
            }
        }
    }

    private const BLOCKED_PDF = 'No hay una copia del PDF de acceso abierto que se pueda descargar: la editorial la restringe.';

    /**
     * @param  array<int, string>  $urls
     * @param  list<string>  $errors
     * @param  array<string, true>  $tried
     * @return array{text: string, origin: string, url: string}|null
     */
    private function tryPdfs(array $urls, float $deadline, array &$errors, array &$tried): ?array
    {
        $pending = [];
        foreach ($urls as $url) {
            if (! isset($tried[$url])) {
                $tried[$url] = true;
                $pending[] = $url;
            }
        }

        if ($pending === []) {
            return null;
        }

        try {
            $pdf = $this->downloader->downloadAny($pending, $deadline);
        } catch (PdfException $e) {
            $errors[] = (string) ($e->details ?? $e->getMessage());

            return null;
        }

        try {
            return ['text' => $this->extractor->extractFromBinary($pdf['binary']), 'origin' => 'pdf', 'url' => $pdf['url']];
        } catch (PdfException $e) {
            // PDF escaneado o dañado: se siguen probando las otras fuentes.
            $errors[] = $pdf['url'].' => '.$e->getMessage();

            return null;
        }
    }

    public static function arxivPdf(string $arxivId): string
    {
        $arxivId = trim((string) preg_replace('#^(?:arxiv:|https?://arxiv\.org/(?:abs|pdf)/)#i', '', trim($arxivId)));

        return preg_match('#^(?:\d{4}\.\d{4,5}|[a-z\-]+(?:\.[A-Z]{2})?/\d{7})(?:v\d+)?$#i', $arxivId) === 1
            ? 'https://arxiv.org/pdf/'.$arxivId
            : '';
    }

    /**
     * Las fichas de Semantic Scholar no contienen el PDF y solo consumen tiempo.
     */
    private static function isUsefulLanding(string $url): bool
    {
        $host = strtolower((string) parse_url(trim($url), PHP_URL_HOST));

        return $host !== '' && ! in_array($host, ['www.semanticscholar.org', 'semanticscholar.org'], true);
    }

    private static function secondsLeft(float $deadline, int $max): int
    {
        return max(0, min($max, (int) floor($deadline - microtime(true))));
    }
}
