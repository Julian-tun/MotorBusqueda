<?php

namespace App\Actions;

use App\Actions\Concerns\GeneratesFullSummary;
use App\Data\ArticleSummaryResult;
use App\Enums\TextOrigin;
use App\Repositories\Contracts\ArticleTextRepository;
use App\Repositories\Contracts\SummaryRepository;
use App\Services\Ai\AiChat;
use App\Services\Pdf\PdfSectionExtractor;
use App\Services\Pdf\PdfTextExtractor;
use App\Support\PaperId;

/**
 * F10 — Resume un PDF subido por el usuario (port de procesar_pdf.php).
 *
 * El título es el nombre del archivo y el id es el legado `pdf_upload_sections_v1_<md5>`,
 * igual que hoy: subir el mismo PDF dos veces devuelve el resumen de la caché.
 */
final class SummarizeUploadedPdf
{
    use GeneratesFullSummary;

    public function __construct(
        private readonly SummaryRepository $summaries,
        private readonly ArticleTextRepository $texts,
        private readonly AiChat $ai,
        private readonly PdfTextExtractor $extractor,
        private readonly PdfSectionExtractor $sections,
    ) {}

    public function __invoke(string $path, string $originalName): ArticleSummaryResult
    {
        $title = trim(pathinfo($originalName, PATHINFO_FILENAME));
        $title = $title !== '' ? $title : 'PDF subido';

        [$text, $context] = $this->prepareText($this->extractor->extractFromFile($path));
        $paperId = PaperId::legacy($title, $context);

        // El legado guarda el texto antes de consultar la caché; se respeta ese orden.
        $this->storeText($paperId, $title, $text, $context, TextOrigin::Upload);

        if (($hit = $this->cached($paperId)) !== null) {
            return new ArticleSummaryResult($paperId, $hit->displayTitle(), $hit->summary, fromCache: true, stored: true);
        }

        return $this->generate($paperId, $title, $context, 0.25);
    }
}
