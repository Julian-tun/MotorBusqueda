<?php

namespace App\Data;

/**
 * Filtros opcionales de búsqueda. Los valores por defecto equivalen a la búsqueda original.
 */
final readonly class SearchFilters
{
    public const SORTS = ['relevance', 'recent', 'cited'];

    public function __construct(
        public bool $openAccess = false,
        public ?int $yearFrom = null,
        public ?int $yearTo = null,
        public string $sort = 'relevance',
    ) {}

    /**
     * Normaliza el rango (si viene invertido se intercambia) y el orden.
     */
    public static function make(bool $openAccess = false, ?int $yearFrom = null, ?int $yearTo = null, ?string $sort = null): self
    {
        if ($yearFrom !== null && $yearTo !== null && $yearFrom > $yearTo) {
            [$yearFrom, $yearTo] = [$yearTo, $yearFrom];
        }

        return new self($openAccess, $yearFrom, $yearTo, in_array($sort, self::SORTS, true) ? $sort : 'relevance');
    }

    public function hasYears(): bool
    {
        return $this->yearFrom !== null || $this->yearTo !== null;
    }

    /**
     * Rango en formato Semantic Scholar: "2019-2024", "2019-" o "-2024".
     */
    public function semanticScholarYear(): ?string
    {
        return $this->hasYears() ? ($this->yearFrom ?? '').'-'.($this->yearTo ?? '') : null;
    }

    /**
     * Filtro de año en formato OpenAlex.
     */
    public function openAlexYear(): ?string
    {
        return match (true) {
            $this->yearFrom !== null && $this->yearTo !== null => "publication_year:{$this->yearFrom}-{$this->yearTo}",
            $this->yearFrom !== null => 'publication_year:>'.($this->yearFrom - 1),
            $this->yearTo !== null => 'publication_year:<'.($this->yearTo + 1),
            default => null,
        };
    }

    public function cacheKey(): string
    {
        return implode('|', [(int) $this->openAccess, $this->yearFrom ?? '', $this->yearTo ?? '']);
    }
}
