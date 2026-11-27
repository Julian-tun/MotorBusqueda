<?php

namespace App\Repositories\InMemory;

use App\Data\ArticleText;
use App\Repositories\Concerns\NormalizesInput;
use App\Repositories\Contracts\ArticleTextRepository;

final class InMemoryArticleTextRepository implements ArticleTextRepository
{
    use NormalizesInput;

    /** @var array<string, ArticleText> */
    private array $items = [];

    public function find(string $paperId): ?ArticleText
    {
        return $this->items[trim($paperId)] ?? null;
    }

    public function save(ArticleText $text): ArticleText
    {
        $text = $this->prepareText($text);

        return $this->items[$text->paperId] = new ArticleText(
            $text->paperId, $text->title, $text->fullText, $text->contextText, $text->origin, now()->toImmutable(),
        );
    }

    public function delete(string $paperId): bool
    {
        $paperId = trim($paperId);

        if (! isset($this->items[$paperId])) {
            return false;
        }

        unset($this->items[$paperId]);

        return true;
    }
}
