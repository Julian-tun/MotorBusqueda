<?php

namespace App\Repositories\File;

use App\Data\ArticleText;
use App\Enums\TextOrigin;
use App\Repositories\Concerns\NormalizesInput;
use App\Repositories\Contracts\ArticleTextRepository;
use Carbon\CarbonImmutable;

/**
 * Textos de artículos (para el chatbot) guardados como JSON en storage/app/codice/texts.
 */
final class FileArticleTextRepository implements ArticleTextRepository
{
    use NormalizesInput;

    private readonly JsonDirectory $dir;

    public function __construct(?string $path = null)
    {
        $this->dir = new JsonDirectory($path ?? storage_path('app/codice/texts'));
    }

    public function find(string $paperId): ?ArticleText
    {
        $paperId = trim($paperId);
        $data = $paperId === '' ? null : $this->dir->read($paperId);

        if ($data === null) {
            return null;
        }

        return new ArticleText(
            (string) ($data['paperId'] ?? $paperId),
            (string) ($data['titulo'] ?? ''),
            (string) ($data['textoCompleto'] ?? ''),
            (string) ($data['textoContexto'] ?? ''),
            TextOrigin::fromStored(is_string($data['origen'] ?? null) ? $data['origen'] : null),
            is_string($data['updated_at'] ?? null) ? CarbonImmutable::parse($data['updated_at']) : null,
        );
    }

    public function save(ArticleText $text): ArticleText
    {
        $text = $this->prepareText($text);
        $now = now()->toImmutable();

        $this->dir->write($text->paperId, [
            'paperId' => $text->paperId,
            'titulo' => $text->title,
            'textoCompleto' => $text->fullText,
            'textoContexto' => $text->contextText,
            'origen' => $text->origin->value,
            'updated_at' => $now->toIso8601String(),
        ]);

        return new ArticleText($text->paperId, $text->title, $text->fullText, $text->contextText, $text->origin, $now);
    }

    public function delete(string $paperId): bool
    {
        $paperId = trim($paperId);

        return $paperId !== '' && $this->dir->delete($paperId);
    }
}
