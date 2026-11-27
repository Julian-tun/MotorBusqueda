<?php

namespace App\Services\Search;

use App\Data\Paper;
use App\Data\SearchFilters;
use App\Exceptions\SearchException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Str;

/**
 * Cliente de OpenAlex (`/works`), usado como fuente de RESPALDO cuando Semantic Scholar
 * limita (429) o falla (5xx). No requiere API key; si hay CONTACT_EMAIL se envía como
 * `mailto` para entrar en el "polite pool".
 */
final class OpenAlexClient implements PaperSource
{
    private const SELECT = 'id,doi,display_name,publication_year,authorships,abstract_inverted_index,'
        .'primary_location,best_oa_location,open_access,cited_by_count';

    public function __construct(private readonly Http $http) {}

    public function name(): string
    {
        return 'OpenAlex';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function search(string $query, int $limit, SearchFilters $filters = new SearchFilters): array
    {
        $params = [
            'search' => $query,
            'per-page' => $limit,
            'select' => self::SELECT,
        ];

        $filter = array_filter([
            // Acceso abierto, con abstract y solo artículos o revisiones (descarta datasets, capítulos sueltos, etc.).
            $filters->openAccess ? 'open_access.is_oa:true,has_abstract:true,type:article|review' : null,
            $filters->openAlexYear(),
        ]);

        if ($filter !== []) {
            $params['filter'] = implode(',', $filter);
        }

        $email = trim((string) config('codice.search.contact_email'));
        if ($email !== '') {
            $params['mailto'] = $email;
        }

        try {
            $response = $this->http
                ->acceptJson()
                ->withUserAgent((string) config('codice.http.user_agent'))
                ->connectTimeout(10)
                ->timeout((int) config('codice.search.openalex.timeout'))
                ->get((string) config('codice.search.openalex.url'), $params);
        } catch (ConnectionException $e) {
            throw new SearchException('No se pudo conectar con OpenAlex.', 502, $e->getMessage(), $e);
        }

        if (! $response->successful()) {
            throw new SearchException(
                "OpenAlex respondió con HTTP {$response->status()}.",
                $response->status() === 429 ? 429 : 502,
                Str::limit($response->body(), 300),
            );
        }

        $results = $response->json('results');

        if (! is_array($results)) {
            throw new SearchException('OpenAlex no devolvió JSON válido.', 502, Str::limit($response->body(), 300));
        }

        $papers = [];
        foreach ($results as $work) {
            if (is_array($work) && trim((string) ($work['display_name'] ?? '')) !== '') {
                $papers[] = $this->map($work);
            }
        }

        return $papers;
    }

    /**
     * @param  array<string, mixed>  $work
     */
    private function map(array $work): Paper
    {
        $doi = self::stripDoi((string) ($work['doi'] ?? ''));
        $primary = (array) ($work['primary_location'] ?? []);
        $bestOa = (array) ($work['best_oa_location'] ?? []);

        $pdfUrl = $bestOa['pdf_url'] ?? $primary['pdf_url'] ?? null;
        $landing = $primary['landing_page_url'] ?? $bestOa['landing_page_url'] ?? ($work['open_access']['oa_url'] ?? null);
        $openAlexId = Str::afterLast((string) ($work['id'] ?? ''), '/');

        return new Paper(
            paperId: $openAlexId !== '' ? 'oa:'.$openAlexId : '',
            title: trim(strip_tags((string) $work['display_name'])),
            authors: array_values(array_filter(array_map(
                fn ($a) => is_array($a) && ! empty($a['author']['display_name'])
                    ? ['name' => (string) $a['author']['display_name']]
                    : null,
                (array) ($work['authorships'] ?? []),
            ))),
            year: is_numeric($work['publication_year'] ?? null) ? (int) $work['publication_year'] : null,
            abstract: self::rebuildAbstract($work['abstract_inverted_index'] ?? null),
            url: (string) ($landing ?: ($doi !== '' ? 'https://doi.org/'.$doi : ($work['id'] ?? ''))),
            pdfUrl: is_string($pdfUrl) && $pdfUrl !== '' ? $pdfUrl : null,
            citationCount: is_numeric($work['cited_by_count'] ?? null) ? (int) $work['cited_by_count'] : null,
            venue: (string) ($primary['source']['display_name'] ?? ''),
            externalIds: array_filter(['DOI' => $doi, 'OpenAlex' => $openAlexId]),
            source: $this->name(),
        );
    }

    /**
     * OpenAlex entrega el abstract como índice invertido {palabra: [posiciones]}.
     */
    public static function rebuildAbstract(mixed $index): string
    {
        if (! is_array($index) || $index === []) {
            return '';
        }

        $words = [];
        foreach ($index as $word => $positions) {
            foreach ((array) $positions as $position) {
                if (is_int($position) && $position >= 0 && $position < 20000) {
                    $words[$position] = (string) $word;
                }
            }
        }

        ksort($words);

        return trim(implode(' ', $words));
    }

    public static function stripDoi(string $doi): string
    {
        return trim((string) preg_replace('#^https?://(?:dx\.)?doi\.org/#i', '', trim($doi)));
    }
}
