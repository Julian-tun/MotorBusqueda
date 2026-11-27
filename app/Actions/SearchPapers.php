<?php

namespace App\Actions;

use App\Data\Paper;
use App\Data\SearchResult;
use App\Services\Search\ScholarlySearch;

/**
 * F2 — Busca artículos y aplica el mismo filtro que la UI legada: con título y con abstract,
 * PDF o URL; como máximo 10 resultados visibles (se piden 15 para compensar el filtrado).
 */
final class SearchPapers
{
    public const VISIBLE = 10;

    public const REQUESTED = 15;

    public function __construct(private readonly ScholarlySearch $search) {}

    public function __invoke(string $query, int $limit = self::REQUESTED, bool $openAccess = false): SearchResult
    {
        $result = $this->search->search($query, $limit, $openAccess);

        $papers = array_values(array_filter($result->papers, fn (Paper $p) => $p->isUseful()));

        if ($openAccess) {
            // Primero los que el servidor puede descargar solo (orden estable dentro de cada grupo).
            usort($papers, fn (Paper $a, Paper $b) => (int) ! $a->isAutoDownloadable() <=> (int) ! $b->isAutoDownloadable());
        }

        return new SearchResult(
            array_slice($papers, 0, self::VISIBLE),
            $result->source,
            $result->fallback,
            $result->notice,
        );
    }
}
