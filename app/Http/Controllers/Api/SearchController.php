<?php

namespace App\Http\Controllers\Api;

use App\Actions\SearchPapers;
use App\Data\Paper;
use App\Http\Controllers\Controller;
use App\Http\Requests\SearchRequest;
use Illuminate\Http\JsonResponse;

/**
 * F2 — GET /api/search?query=…&limit=… (antes buscar_articulos.php).
 */
class SearchController extends Controller
{
    public function __invoke(SearchRequest $request, SearchPapers $search): JsonResponse
    {
        $result = $search($request->searchQuery(), $request->limit(), $request->openAccess());

        return response()->json([
            'data' => array_map(fn (Paper $p) => $p->toArray(), $result->papers),
            'total' => $result->count(),
            'source' => $result->source,
            'fallback' => $result->fallback,
            'notice' => $result->notice,
            'openAccess' => $request->openAccess(),
        ]);
    }
}
