<?php

namespace App\Data;

/**
 * Resultado de resumir un artículo (buscador o PDF subido).
 */
final readonly class ArticleSummaryResult
{
    public const BASIS_FULL_TEXT = 'texto_completo';

    public const BASIS_ABSTRACT = 'abstract';

    public function __construct(
        public string $paperId,
        public string $title,
        public string $summary,
        public bool $fromCache,
        public bool $stored,
        public ?string $storageError = null,
        public string $basis = self::BASIS_FULL_TEXT,
    ) {}

    public function withBasis(string $basis): self
    {
        return new self($this->paperId, $this->title, $this->summary, $this->fromCache, $this->stored, $this->storageError, $basis);
    }

    public function isAbstractOnly(): bool
    {
        return $this->basis === self::BASIS_ABSTRACT;
    }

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

    public function notice(): ?string
    {
        return $this->isAbstractOnly()
            ? 'La editorial no permite descargar el texto completo de forma automática, así que este resumen se basa en el abstract. Para un análisis completo, descarga el PDF desde el artículo original y súbelo en «Subir PDF».'
            : null;
    }
}
