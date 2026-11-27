<?php

namespace App\Actions;

use App\Repositories\Contracts\ArticleTextRepository;
use App\Repositories\Contracts\SummaryRepository;

/**
 * F12 — Elimina un resumen de la biblioteca y su texto asociado.
 *
 * Corrige B5: el legado devolvía "ok" aunque solo hubiera borrado una de las dos partes y
 * nunca comprobaba el texto. Ahora se informa con precisión qué se borró.
 */
final class DeleteSummary
{
    public function __construct(
        private readonly SummaryRepository $summaries,
        private readonly ArticleTextRepository $texts,
    ) {}

    /**
     * @return array{summary: bool, text: bool}
     */
    public function __invoke(string $paperId): array
    {
        return [
            'summary' => $this->summaries->delete($paperId),
            'text' => $this->texts->delete($paperId),
        ];
    }
}
