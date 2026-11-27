<?php

namespace App\Http\Controllers\Api;

use App\Actions\DeleteSummary;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * F12 — DELETE /api/summaries/{paperId} (antes eliminar_resumen.php).
 */
class SummaryController extends Controller
{
    public function destroy(string $paperId, DeleteSummary $delete): JsonResponse
    {
        $deleted = $delete($paperId);

        if (! $deleted['summary'] && ! $deleted['text']) {
            return response()->json(['error' => 'No se encontró el resumen.'], 404);
        }

        return response()->json([
            'ok' => true,
            'eliminado' => ['resumen' => $deleted['summary'], 'texto' => $deleted['text']],
        ]);
    }
}
