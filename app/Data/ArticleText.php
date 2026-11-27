<?php

namespace App\Data;

use App\Enums\TextOrigin;
use Carbon\CarbonImmutable;

/**
 * Texto extraído de un artículo, guardado en la colección `textos_articulos`.
 *
 * Mapeo: paperId → paperId · titulo → title · textoCompleto → fullText
 *        textoContexto → contextText · origen → origin
 */
final readonly class ArticleText
{
    public function __construct(
        public string $paperId,
        public string $title,
        public string $fullText,
        public string $contextText = '',
        public TextOrigin $origin = TextOrigin::Unknown,
        public ?CarbonImmutable $updatedAt = null,
    ) {}

    /**
     * Texto más completo disponible (el chatbot prefiere el texto íntegro).
     */
    public function bestText(): string
    {
        return trim($this->fullText) !== '' ? $this->fullText : $this->contextText;
    }

    public function isEmpty(): bool
    {
        return trim($this->fullText) === '' && trim($this->contextText) === '';
    }
}
