<?php

namespace App\Services\Search;

use App\Data\Paper;
use App\Data\SearchFilters;
use App\Data\SearchResult;
use App\Exceptions\SearchException;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Log;

/**
 * Agregador de búsqueda: Semantic Scholar como fuente principal y OpenAlex como respaldo
 * cuando la principal no está configurada o falla de forma transitoria (429 / 5xx / red).
 *
 * Los resultados se cachean por consulta (30 min por defecto) para ahorrar cuota.
 */
final class ScholarlySearch
{
    public function __construct(
        private readonly SemanticScholarClient $primary,
        private readonly OpenAlexClient $fallback,
        private readonly Cache $cache,
    ) {}

    /**
     * @throws SearchException
     */
    public function search(string $query, int $limit = 10, SearchFilters $filters = new SearchFilters): SearchResult
    {
        $query = trim((string) preg_replace('/\s+/u', ' ', $query));
        $limit = max(1, min((int) config('codice.search.max_results', 20), $limit));

        if ($query === '') {
            throw new SearchException('Escribe un tema de búsqueda.', 400);
        }

        $key = 'search:v3:'.md5(mb_strtolower($query, 'UTF-8').'|'.$limit.'|'.$filters->cacheKey());
        $cached = $this->cache->get($key);

        if (is_array($cached) && isset($cached['papers'], $cached['source'])) {
            return new SearchResult(
                array_map(fn (array $p) => Paper::fromArray($p), $cached['papers']),
                (string) $cached['source'],
                (bool) ($cached['fallback'] ?? false),
                $cached['notice'] ?? null,
            );
        }

        $result = $this->searchSources($query, $limit, $filters);

        // Solo se cachean resultados no vacíos de la fuente principal o de respaldo.
        if ($result->papers !== []) {
            $this->cache->put($key, [
                'papers' => array_map(fn (Paper $p) => $this->serializable($p), $result->papers),
                'source' => $result->source,
                'fallback' => $result->fallback,
                'notice' => $result->notice,
            ], now()->addMinutes((int) config('codice.search.cache_minutes', 30)));
        }

        return $result;
    }

    private function searchSources(string $query, int $limit, SearchFilters $filters): SearchResult
    {
        if (! $this->primary->isConfigured()) {
            Log::warning('SEMANTIC_SCHOLAR_API_KEY no definida: se usa OpenAlex.');

            return new SearchResult($this->fallback->search($query, $limit, $filters), $this->fallback->name(), true);
        }

        try {
            return new SearchResult($this->primary->search($query, $limit, $filters), $this->primary->name());
        } catch (SearchException $primaryError) {
            if (! $primaryError->isTransient()) {
                throw $primaryError;
            }

            Log::warning('Semantic Scholar falló; se usa OpenAlex como respaldo.', [
                'status' => $primaryError->status,
                'details' => $primaryError->details,
            ]);

            try {
                return new SearchResult(
                    $this->fallback->search($query, $limit, $filters),
                    $this->fallback->name(),
                    true,
                    'Semantic Scholar no respondió; resultados obtenidos de OpenAlex.',
                );
            } catch (SearchException $fallbackError) {
                // Se informa el error de la fuente principal, que es el que el usuario espera ver.
                throw new SearchException(
                    $primaryError->getMessage().' Intenta nuevamente en unos segundos.',
                    $primaryError->status === 429 ? 429 : 502,
                    trim(($primaryError->details ?? '').' | OpenAlex: '.$fallbackError->getMessage(), ' |'),
                    $primaryError,
                );
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function serializable(Paper $paper): array
    {
        $data = $paper->toArray();
        $data['externalIds'] = (array) $data['externalIds'];

        return $data;
    }
}
