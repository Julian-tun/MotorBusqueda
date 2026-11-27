<?php

namespace App\Data;

final readonly class SearchResult
{
    /**
     * @param  list<Paper>  $papers
     * @param  string|null  $searchedAs  consulta realmente enviada (p. ej. traducida al inglés)
     */
    public function __construct(
        public array $papers,
        public string $source,
        public bool $fallback = false,
        public ?string $notice = null,
        public ?string $searchedAs = null,
    ) {}

    public function count(): int
    {
        return count($this->papers);
    }
}
