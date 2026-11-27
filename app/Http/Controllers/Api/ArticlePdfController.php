<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ArticlePdfRequest;
use App\Services\FullText\FullTextRetriever;
use App\Support\Text;
use Illuminate\Http\Response;

/**
 * POST /api/articles/pdf — descarga el PDF original de acceso abierto de un artículo.
 *
 * El servidor localiza la copia (editorial, arXiv, repositorios) con el mismo mecanismo que
 * el resumen, así el usuario lo obtiene aunque el sitio de origen bloquee las descargas
 * directas desde el navegador. Solo se entregan PDFs válidos (cabecera %PDF) y cada URL
 * pasa por la protección SSRF del descargador.
 */
class ArticlePdfController extends Controller
{
    public function __invoke(ArticlePdfRequest $request, FullTextRetriever $retriever): Response
    {
        @set_time_limit(150);

        $pdf = $retriever->downloadPdf(
            pdfUrl: (string) $request->input('pdfUrl', ''),
            articleUrl: (string) $request->input('articleUrl', ''),
            doi: (string) $request->input('doi', ''),
            arxivId: (string) $request->input('arxivId', ''),
        );

        $name = Text::fileName((string) $request->input('title', ''), 'articulo').'.pdf';

        return response($pdf['binary'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Source-Url' => mb_substr($pdf['url'], 0, 500),
        ]);
    }
}
