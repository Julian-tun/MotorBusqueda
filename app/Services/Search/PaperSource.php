<?php

namespace App\Services\Search;

use App\Data\Paper;
use App\Exceptions\SearchException;

interface PaperSource
{
    /**
     * Nombre visible de la fuente ("Semantic Scholar", "OpenAlex").
     */
    public function name(): string;

    /**
     * Indica si la fuente tiene la configuración mínima para usarse.
     */
    public function isConfigured(): bool;

    /**
     * @param  bool  $openAccess  solo artículos con texto completo de acceso abierto
     * @return list<Paper>
     *
     * @throws SearchException
     */
    public function search(string $query, int $limit, bool $openAccess = false): array;
}
