<?php

namespace App\Services\Search;

use App\Data\Paper;
use App\Data\SearchFilters;
use App\Exceptions\SearchException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Str;

/**
 * Cliente de Semantic Scholar Graph API (`/paper/search`). Port de buscar_articulos.php.
 */
final class SemanticScholarClient implements PaperSource
{
    public function __construct(private readonly Http $http) {}

    public function name(): string
    {
        return 'Semantic Scholar';
    }

    public function isConfigured(): bool
    {
        return trim((string) config('codice.search.semantic_scholar.api_key')) !== '';
    }

    public function search(string $query, int $limit, SearchFilters $filters = new SearchFilters): array
    {
        if (! $this->isConfigured()) {
            throw new SearchException(
                'La API Key de Semantic Scholar no está configurada. Define SEMANTIC_SCHOLAR_API_KEY.',
                500,
            );
        }

        $config = config('codice.search.semantic_scholar');

        try {
            $response = $this->http
                ->withHeaders([
                    'x-api-key' => trim((string) $config['api_key']),
                    'Accept' => 'application/json',
                ])
                ->withUserAgent((string) config('codice.http.user_agent'))
                ->connectTimeout(10)
                ->timeout((int) $config['timeout'])
                ->get((string) $config['url'], array_filter([
                    'query' => $query,
                    'limit' => $limit,
                    'fields' => (string) $config['fields'],
                    // Parámetro sin valor: restringe a artículos con PDF público.
                    'openAccessPdf' => $filters->openAccess ? '' : null,
                    'year' => $filters->semanticScholarYear(),
                ], fn ($v) => $v !== null));
        } catch (ConnectionException $e) {
            throw new SearchException('No se pudo conectar con Semantic Scholar.', 502, $e->getMessage(), $e);
        }

        if (! $response->successful()) {
            $json = $response->json();
            $detail = is_array($json) ? ($json['message'] ?? $json['error'] ?? null) : null;

            throw new SearchException(
                "Semantic Scholar respondió con HTTP {$response->status()}.",
                $response->status() === 429 ? 429 : ($response->serverError() ? 503 : 502),
                is_string($detail) ? $detail : Str::limit($response->body(), 300),
                transient: $response->status() === 429 || $response->serverError(),
            );
        }

        $json = $response->json();

        if (! is_array($json)) {
            throw new SearchException('Semantic Scholar no devolvió JSON válido.', 502, Str::limit($response->body(), 300));
        }

        $papers = [];

        foreach ((array) ($json['data'] ?? []) as $item) {
            if (! is_array($item) || trim((string) ($item['title'] ?? '')) === '') {
                continue;
            }

            $papers[] = $this->map($item);
        }

        return $papers;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function map(array $item): Paper
    {
        $pdf = $item['openAccessPdf'] ?? null;

        return new Paper(
            paperId: (string) ($item['paperId'] ?? ''),
            title: trim((string) $item['title']),
            authors: array_values(array_filter(array_map(
                fn ($a) => is_array($a) && trim((string) ($a['name'] ?? '')) !== '' ? ['name' => trim((string) $a['name'])] : null,
                (array) ($item['authors'] ?? []),
            ))),
            year: is_numeric($item['year'] ?? null) ? (int) $item['year'] : null,
            abstract: trim((string) ($item['abstract'] ?? '')),
            url: (string) ($item['url'] ?? ''),
            pdfUrl: is_array($pdf) && ! empty($pdf['url']) ? (string) $pdf['url'] : null,
            citationCount: is_numeric($item['citationCount'] ?? null) ? (int) $item['citationCount'] : null,
            venue: (string) ($item['venue'] ?? ''),
            externalIds: array_map('strval', array_filter((array) ($item['externalIds'] ?? []), 'is_scalar')),
            source: $this->name(),
        );
    }
}
