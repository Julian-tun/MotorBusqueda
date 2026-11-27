<?php

namespace App\Data;

/**
 * Resultado de resumir un artículo (buscador o PDF subido).
 */
final readonly class ArticleSummaryResult
{
    public function __construct(
        public string $paperId,
        public string $title,
        public string $summary,
        public bool $fromCache,
        public bool $stored,
        public ?string $storageError = null,
    ) {}

    public function source(): string
    {
        return match (true) {
            $this->fromCache => 'MongoDB',
            $this->stored => 'OpenAI + MongoDB',
            default => 'OpenAI',
        };
    }

    public function message(): string
    {
        return match (true) {
            $this->fromCache => 'Resumen encontrado en caché.',
            $this->stored => 'Resumen generado y guardado correctamente.',
            default => 'Resumen generado, pero NO se pudo guardar en MongoDB.',
        };
    }
}
