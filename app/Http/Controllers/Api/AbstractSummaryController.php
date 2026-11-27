<?php

namespace App\Http\Controllers\Api;

use App\Actions\SummarizeAbstract;
use App\Http\Controllers\Controller;
use App\Http\Requests\AbstractSummaryRequest;
use Illuminate\Http\JsonResponse;

/**
 * F4 — POST /api/abstract-summary (antes proxy.php).
 */
class AbstractSummaryController extends Controller
{
    public function __invoke(AbstractSummaryRequest $request, SummarizeAbstract $summarize): JsonResponse
    {
        return response()->json(['resumen' => $summarize((string) $request->input('abstract'))]);
    }
}
