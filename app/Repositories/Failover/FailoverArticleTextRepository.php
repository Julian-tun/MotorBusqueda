<?php

namespace App\Repositories\Failover;

use App\Data\ArticleText;
use App\Repositories\Contracts\ArticleTextRepository;

/**
 * Textos del chatbot: MongoDB con respaldo automático en disco.
 */
final class FailoverArticleTextRepository implements ArticleTextRepository
{
    public function __construct(
        private readonly ArticleTextRepository $primary,
        private readonly ArticleTextRepository $fallback,
        private readonly StorageHealth $health,
    ) {}

    public function find(string $paperId): ?ArticleText
    {
        return $this->health->run(
            fn () => $this->primary->find($paperId) ?? $this->fallback->find($paperId),
            fn () => $this->fallback->find($paperId),
        );
    }

    public function save(ArticleText $text): ArticleText
    {
        return $this->health->run(
            fn () => $this->primary->save($text),
            fn () => $this->fallback->save($text),
        );
    }

    public function delete(string $paperId): bool
    {
        $deletedLocal = $this->fallback->delete($paperId);

        return $this->health->run(
            fn () => $this->primary->delete($paperId) || $deletedLocal,
            fn () => $deletedLocal,
        );
    }
}
