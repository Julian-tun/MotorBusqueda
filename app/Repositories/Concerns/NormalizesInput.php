<?php

namespace App\Repositories\Concerns;

use App\Data\ArticleText;
use App\Support\Text;
use InvalidArgumentException;

/**
 * Reglas de validación y limpieza comunes a todas las implementaciones de repositorio,
 * para que Mongo y memoria se comporten exactamente igual.
 */
trait NormalizesInput
{
    protected function requirePaperId(string $paperId): string
    {
        $paperId = trim($paperId);

        if ($paperId === '') {
            throw new InvalidArgumentException('El paperId no puede estar vacío.');
        }

        return $paperId;
    }

    /**
     * @param  list<string>  $paperIds
     * @return list<string>
     */
    protected function uniqueIds(array $paperIds): array
    {
        $ids = array_map(fn ($id) => trim((string) $id), $paperIds);

        return array_values(array_unique(array_filter($ids, fn (string $id) => $id !== '')));
    }

    protected function clampLimit(int $limit): int
    {
        return max(1, min(200, $limit));
    }

    protected function prepareText(ArticleText $text): ArticleText
    {
        $prepared = new ArticleText(
            paperId: $this->requirePaperId($text->paperId),
            title: trim($text->title),
            fullText: Text::clean($text->fullText, (int) config('codice.pdf.max_full_text_chars', 180000)),
            contextText: Text::clean($text->contextText, (int) config('codice.pdf.max_context_store_chars', 50000)),
            origin: $text->origin,
        );

        if ($prepared->isEmpty()) {
            throw new InvalidArgumentException('No se puede guardar el texto del artículo: texto vacío.');
        }

        return $prepared;
    }
}
