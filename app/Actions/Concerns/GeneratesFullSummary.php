<?php

namespace App\Actions\Concerns;

use App\Data\ArticleSummaryResult;
use App\Data\ArticleText;
use App\Data\Summary;
use App\Enums\TextOrigin;
use App\Exceptions\PdfException;
use App\Exceptions\StorageUnavailableException;
use App\Repositories\Contracts\ArticleTextRepository;
use App\Repositories\Contracts\SummaryRepository;
use App\Services\Ai\AiChat;
use App\Services\Ai\Prompts;
use App\Services\Pdf\PdfSectionExtractor;
use App\Support\Text;
use Illuminate\Support\Facades\Log;

/**
 * Pasos comunes a "resumir artículo del buscador" y "resumir PDF subido".
 *
 * La persistencia es "best effort", como en el legado: si MongoDB falla, el usuario recibe
 * igualmente el resumen generado (con stored=false y el motivo).
 *
 * @property-read SummaryRepository $summaries
 * @property-read ArticleTextRepository $texts
 * @property-read AiChat $ai
 * @property-read PdfSectionExtractor $sections
 */
trait GeneratesFullSummary
{
    /**
     * @return array{0: string, 1: string} [texto normalizado, contexto]
     */
    protected function prepareText(string $rawText, string $abstract = ''): array
    {
        $text = Text::normalize($rawText);

        if ($text === '') {
            throw PdfException::unreadable('El PDF no contiene texto legible para procesar.');
        }

        $context = $this->sections->buildContext($text, $abstract);

        if (trim($context) === '') {
            throw PdfException::unreadable('No se pudo construir contexto suficiente del PDF para resumir.');
        }

        return [$text, $context];
    }

    protected function cached(string $paperId): ?Summary
    {
        try {
            $summary = $this->summaries->find($paperId);
        } catch (StorageUnavailableException $e) {
            Log::warning('Caché de resúmenes no disponible.', ['error' => $e->getMessage()]);

            return null;
        }

        return $summary?->hasSummary() ? $summary : null;
    }

    protected function storeText(string $paperId, string $title, string $text, string $context, TextOrigin $origin): void
    {
        try {
            $this->texts->save(new ArticleText($paperId, $title, $text, $context, $origin));
        } catch (StorageUnavailableException $e) {
            Log::warning('No se pudo guardar el texto del artículo.', ['paperId' => $paperId, 'error' => $e->getMessage()]);
        }
    }

    protected function generate(string $paperId, string $title, string $context, float $temperature): ArticleSummaryResult
    {
        $summary = $this->ai->complete(Prompts::fullSummary($title, $context), $temperature);

        try {
            $this->summaries->save($paperId, $title, $summary);

            return new ArticleSummaryResult($paperId, $title, $summary, fromCache: false, stored: true);
        } catch (StorageUnavailableException $e) {
            return new ArticleSummaryResult($paperId, $title, $summary, false, false, $e->getMessage());
        }
    }
}
