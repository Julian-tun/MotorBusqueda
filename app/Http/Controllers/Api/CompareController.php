<?php

namespace App\Http\Controllers\Api;

use App\Actions\CompareArticles;
use App\Http\Controllers\Controller;
use App\Http\Requests\CompareRequest;
use App\Support\AcademicText;
use Illuminate\Http\JsonResponse;

/**
 * F16 — POST /api/compare (antes comparar_responder.php).
 */
class CompareController extends Controller
{
    public function __invoke(CompareRequest $request, CompareArticles $compare): JsonResponse
    {
        $comparison = $compare($request->paperIds());

        return response()->json([
            'comparacion' => $comparison,
            'comparacionHtml' => AcademicText::toHtml($comparison),
        ]);
    }
}
