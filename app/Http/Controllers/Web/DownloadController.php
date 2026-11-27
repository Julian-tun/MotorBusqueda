<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Repositories\Contracts\SummaryRepository;
use App\Services\Export\SummaryExporter;
use Illuminate\Http\Response;

/**
 * F13 — GET /resumenes/{paperId}/descargar/{formato} (antes descargar_formato.php).
 */
class DownloadController extends Controller
{
    public function __invoke(string $paperId, string $format, SummaryRepository $summaries, SummaryExporter $exporter): Response
    {
        $summary = $summaries->find($paperId);

        abort_if($summary === null || ! $summary->hasSummary(), 404, 'No existe ese resumen en la biblioteca.');

        $file = $exporter->export($summary, $format);

        return response($file['content'], 200, [
            'Content-Type' => $file['mime'],
            'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
