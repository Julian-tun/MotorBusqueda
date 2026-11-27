<?php

namespace App\Actions;

use App\Data\Paper;
use App\Data\SearchFilters;
use App\Data\SearchResult;
use App\Services\Ai\QueryTranslator;
use App\Services\Search\ScholarlySearch;

/**
 * F2 — Busca artículos y aplica el mismo filtro que la UI legada: con título y con abstract,
 * PDF o URL; como máximo 10 resultados visibles (se piden 15 para compensar el filtrado).
 *
 * Extras: filtros (acceso abierto, años), orden (relevancia, recientes, citados) y traducción
 * opcional de la consulta al inglés.
 */
final class SearchPapers
{
    public const VISIBLE = 10;

    public const REQUESTED = 15;

    public function __construct(
        private readonly ScholarlySearch $search,
        private readonly QueryTranslator $translator,
    ) {}

    public function __invoke(
        string $query,
        int $limit = self::REQUESTED,
        SearchFilters|bool $filters = false,
        bool $translate = false,
    ): SearchResult {
        $filters = $filters instanceof SearchFilters ? $filters : new SearchFilters(openAccess: $filters);
        $english = $translate ? $this->translator->toEnglish($query) : null;

        $result = $this->search->search($english ?? $query, $limit, $filters);

        $papers = array_values(array_filter($result->papers, fn (Paper $p) => $p->isUseful()));
        $papers = $this->sort($papers, $filters);

        return new SearchResult(
            array_slice($papers, 0, self::VISIBLE),
            $result->source,
            $result->fallback,
            $result->notice,
            $english,
        );
    }

    /**
     * Orden estable: usort conserva el orden de relevancia dentro de cada empate (PHP 8+).
     *
     * @param  list<Paper>  $papers
     * @return list<Paper>
     */
    private function sort(array $papers, SearchFilters $filters): array
    {
        match ($filters->sort) {
            'recent' => usort($papers, fn (Paper $a, Paper $b) => ($b->year ?? 0) <=> ($a->year ?? 0)),
            'cited' => usort($papers, fn (Paper $a, Paper $b) => ($b->citationCount ?? -1) <=> ($a->citationCount ?? -1)),
            // Relevancia: con «solo descargables», primero los que el servidor puede descargar solo.
            default => $filters->openAccess
                ? usort($papers, fn (Paper $a, Paper $b) => (int) ! $a->isAutoDownloadable() <=> (int) ! $b->isAutoDownloadable())
                : null,
        };

        return $papers;
    }
}
