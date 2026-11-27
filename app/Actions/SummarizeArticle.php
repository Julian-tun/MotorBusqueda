<?php

namespace App\Actions;

use App\Actions\Concerns\GeneratesFullSummary;
use App\Data\ArticleSummaryResult;
use App\Enums\TextOrigin;
use App\Repositories\Contracts\ArticleTextRepository;
use App\Repositories\Contracts\SummaryRepository;
use App\Services\Ai\AiChat;
use App\Services\Pdf\PdfDownloader;
use App\Services\Pdf\PdfSectionExtractor;
use App\Services\Pdf\PdfTextExtractor;
use App\Support\PaperId;

/**
 * F5 + F9 — Resume el PDF completo de un artículo del buscador (port de procesar_articulo.php).
 *
 * Corrige B1: con el id de la fuente (`s2:<id>` / `oa:<id>`) se consulta la caché ANTES de
 * descargar nada, así que un artículo ya resumido responde al instante. Para no perder los
 * resúmenes guardados por la versión legada, tras extraer el texto se busca también el id
 * `pdf_upload_sections_v1_<md5>`.
 */
final class SummarizeArticle
{
    use GeneratesFullSummary;

    public function __construct(
        private readonly SummaryRepository $summaries,
        private readonly ArticleTextRepository $texts,
        private readonly AiChat $ai,
        private readonly PdfDownloader $downloader,
        private readonly PdfTextExtractor $extractor,
        private readonly PdfSectionExtractor $sections,
    ) {}

    public function __invoke(
        string $title,
        string $pdfUrl = '',
        string $articleUrl = '',
        string $doi = '',
        string $abstract = '',
        string $sourcePaperId = '',
    ): ArticleSummaryResult {
        $title = trim($title) !== '' ? trim($title) : 'Artículo científico';
        $stableId = PaperId::fromSource($sourcePaperId);

        // 1) Caché por id estable: sin descarga.
        if ($stableId !== null && ($hit = $this->cached($stableId)) !== null) {
            return new ArticleSummaryResult($hit->paperId, $hit->displayTitle(), $hit->summary, fromCache: true, stored: true);
        }

        // 2) Descargar, extraer y seleccionar secciones.
        $pdf = $this->downloader->download($pdfUrl, $articleUrl, $doi);
        [$text, $context] = $this->prepareText($this->extractor->extractFromBinary($pdf['binary']), $abstract);

        // 3) Compatibilidad con los resúmenes guardados por la versión legada.
        $legacyId = PaperId::legacy($title, $context);
        if (($hit = $this->cached($legacyId)) !== null) {
            $this->storeText($legacyId, $title, $text, $context, TextOrigin::Search);

            return new ArticleSummaryResult($legacyId, $hit->displayTitle(), $hit->summary, fromCache: true, stored: true);
        }

        // 4) Generar con IA y guardar resumen + texto (para el chatbot).
        $paperId = $stableId ?? $legacyId;
        $this->storeText($paperId, $title, $text, $context, TextOrigin::Search);

        return $this->generate($paperId, $title, $context, 0.2);
    }
}
