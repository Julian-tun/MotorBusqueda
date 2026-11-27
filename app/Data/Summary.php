<?php

namespace App\Data;

use Carbon\CarbonImmutable;

/**
 * Resumen guardado en la colección `resumenes_cache`.
 *
 * Mapeo de campos (sin renombrar nada en la base de datos):
 *   paperId → paperId · titulo → title · resumen → summary
 *   fecha_generacion → generatedAt · updated_at → updatedAt
 */
final readonly class Summary
{
    public function __construct(
        public string $paperId,
        public string $title,
        public string $summary,
        public ?CarbonImmutable $generatedAt = null,
        public ?CarbonImmutable $updatedAt = null,
    ) {}

    public function displayTitle(): string
    {
        return $this->title !== '' ? $this->title : 'Artículo sin título';
    }

    /**
     * Fecha más representativa para mostrar en la biblioteca.
     */
    public function date(): ?CarbonImmutable
    {
        return $this->updatedAt ?? $this->generatedAt;
    }

    public function hasSummary(): bool
    {
        return trim($this->summary) !== '';
    }
}
