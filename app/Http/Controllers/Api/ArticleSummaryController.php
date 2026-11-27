<?php

namespace App\Http\Controllers\Api;

use App\Actions\SummarizeArticle;
use App\Actions\SummarizeUploadedPdf;
use App\Data\ArticleSummaryResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\ArticleSummaryRequest;
use App\Http\Requests\PdfUploadRequest;
use Illuminate\Http\JsonResponse;

/**
 * F5/F10 — Resumen completo: POST /api/articles/summary (antes procesar_articulo.php) y
 * POST /api/pdf-summary (antes procesar_pdf.php).
 */
class ArticleSummaryController extends Controller
{
    public function fromSearch(ArticleSummaryRequest $request, SummarizeArticle $summarize): JsonResponse
    {
        @set_time_limit(180);

        $result = $summarize(
            title: (string) $request->input('title', ''),
            pdfUrl: (string) $request->input('pdfUrl', ''),
            articleUrl: (string) $request->input('articleUrl', ''),
            doi: (string) $request->input('doi', ''),
            abstract: (string) $request->input('abstract', ''),
            sourcePaperId: (string) $request->input('paperId', ''),
            arxivId: (string) $request->input('arxivId', ''),
            pmcid: (string) $request->input('pmcid', ''),
        );

        return $this->respond($result);
    }

    public function fromUpload(PdfUploadRequest $request, SummarizeUploadedPdf $summarize): JsonResponse
    {
        @set_time_limit(180);

        $file = $request->file('pdfFile');

        return $this->respond($summarize((string) $file->getRealPath(), $file->getClientOriginalName()));
    }

    /**
     * Mismo contrato JSON que el legado, más las URLs de descarga y chat.
     */
    private function respond(ArticleSummaryResult $result): JsonResponse
    {
        $id = $result->paperId;
        $links = $result->stored ? [
            'txt' => route('summaries.download', [$id, 'txt'], false),
            'pdf' => route('summaries.download', [$id, 'pdf'], false),
            'word' => route('summaries.download', [$id, 'word'], false),
        ] : null;

        return response()->json([
            'mensaje' => $result->message(),
            'resumen' => $result->summary,
            'titulo' => $result->title,
            'paperId' => $id,
            'fuente' => $result->source(),
            'cache' => $result->fromCache,
            'mongoGuardado' => $result->stored,
            'mongoError' => $result->stored ? null : 'No se pudo guardar el resumen en la base de datos.',
            'archivoResumen' => $links['txt'] ?? null,
            'descargas' => $links,
            'chatUrl' => $result->stored ? route('articles.chat', $id, false) : null,
            'basadoEn' => $result->basis,
            'aviso' => $result->notice(),
        ]);
    }
}
