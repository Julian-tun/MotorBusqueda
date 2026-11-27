<?php

namespace App\Data;

final readonly class SearchResult
{
    /**
     * @param  list<Paper>  $papers
     */
    public function __construct(
        public array $papers,
        public string $source,
        public bool $fallback = false,
        public ?string $notice = null,
    ) {}

    public function count(): int
    {
        return count($this->papers);
    }
}
