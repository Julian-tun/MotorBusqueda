<?php

namespace App\Actions;

use App\Actions\Concerns\GeneratesFullSummary;
use App\Data\ArticleSummaryResult;
use App\Enums\TextOrigin;
use App\Exceptions\PdfException;
use App\Exceptions\StorageUnavailableException;
use App\Repositories\Contracts\ArticleTextRepository;
use App\Repositories\Contracts\SummaryRepository;
use App\Services\Ai\AiChat;
use App\Services\Ai\Prompts;
use App\Services\FullText\FullTextRetriever;
use App\Services\Pdf\PdfSectionExtractor;
use App\Support\PaperId;
use App\Support\Text;

/**
 * F5 + F9 — Resume el texto completo de un artículo del buscador (port de procesar_articulo.php).
 *
 * Corrige B1: con el id de la fuente (`s2:<id>` / `oa:<id>`) se consulta la caché ANTES de
 * descargar nada, así que un artículo ya resumido responde al instante. Para no perder los
 * resúmenes guardados por la versión legada, tras extraer el texto se busca también el id
 * `pdf_upload_sections_v1_<md5>`.
 *
 * Si ninguna fuente entrega el texto completo (editorial cerrada), se resume el abstract
 * y se avisa al usuario; ese resumen se guarda con el sufijo `:abstract` para que un intento
 * posterior con texto completo no quede tapado por él.
 */
final class SummarizeArticle
{
    use GeneratesFullSummary;

    public const ABSTRACT_SUFFIX = ':abstract';

    public function __construct(
        private readonly SummaryRepository $summaries,
        private readonly ArticleTextRepository $texts,
        private readonly AiChat $ai,
        private readonly FullTextRetriever $retriever,
        private readonly PdfSectionExtractor $sections,
    ) {}

    public function __invoke(
        string $title,
        string $pdfUrl = '',
        string $articleUrl = '',
        string $doi = '',
        string $abstract = '',
        string $sourcePaperId = '',
        string $arxivId = '',
        string $pmcid = '',
    ): ArticleSummaryResult {
        $title = trim($title) !== '' ? trim($title) : 'Artículo científico';
        $stableId = PaperId::fromSource($sourcePaperId);

        // 1) Caché por id estable: sin descarga.
        if ($stableId !== null && ($hit = $this->cached($stableId)) !== null) {
            return new ArticleSummaryResult($hit->paperId, $hit->displayTitle(), $hit->summary, fromCache: true, stored: true);
        }

        // 2) Obtener el texto completo (PDF, repositorios o Europe PMC).
        try {
            $fullText = $this->retriever->retrieve($pdfUrl, $articleUrl, $doi, $arxivId, $pmcid);
        } catch (PdfException $e) {
            return $this->fromAbstract($e, $title, $abstract, $stableId);
        }

        [$text, $context] = $this->prepareText($fullText['text'], $abstract);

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

    /**
     * Sin texto completo: resumen basado en el abstract, o el error original si tampoco hay abstract.
     */
    private function fromAbstract(PdfException $reason, string $title, string $abstract, ?string $stableId): ArticleSummaryResult
    {
        $abstract = Text::normalize($abstract);

        if (mb_strlen($abstract, 'UTF-8') < (int) config('codice.pdf.abstract_fallback_min_chars', 200)) {
            throw $reason;
        }

        $paperId = ($stableId ?? PaperId::legacy($title, $abstract)).self::ABSTRACT_SUFFIX;

        if (($hit = $this->cached($paperId)) !== null) {
            return (new ArticleSummaryResult($paperId, $hit->displayTitle(), $hit->summary, fromCache: true, stored: true))
                ->withBasis(ArticleSummaryResult::BASIS_ABSTRACT);
        }

        $context = "Abstract\n".$abstract;
        $this->storeText($paperId, $title, $context, $context, TextOrigin::Search);

        $summary = $this->ai->complete(Prompts::abstractOnlySummary($title, $abstract), 0.2);

        try {
            $this->summaries->save($paperId, $title, $summary);
            $result = new ArticleSummaryResult($paperId, $title, $summary, fromCache: false, stored: true);
        } catch (StorageUnavailableException $e) {
            $result = new ArticleSummaryResult($paperId, $title, $summary, false, false, $e->getMessage());
        }

        return $result->withBasis(ArticleSummaryResult::BASIS_ABSTRACT);
    }
}
