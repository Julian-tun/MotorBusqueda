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
        $filters = $request->filters();
        $result = $search($request->searchQuery(), $request->limit(), $filters, $request->translate());

        return response()->json([
            'data' => array_map(fn (Paper $p) => $p->toArray(), $result->papers),
            'total' => $result->count(),
            'source' => $result->source,
            'fallback' => $result->fallback,
            'notice' => $result->notice,
            'openAccess' => $filters->openAccess,
            'searchedAs' => $result->searchedAs,
            'filters' => ['desde' => $filters->yearFrom, 'hasta' => $filters->yearTo, 'orden' => $filters->sort],
        ]);
    }
}
