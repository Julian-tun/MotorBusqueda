<?php

namespace App\Http\Controllers\Web;

use App\Actions\AnswerArticleQuestion;
use App\Exceptions\StorageUnavailableException;
use App\Http\Controllers\Controller;
use App\Repositories\Contracts\ArticleTextRepository;
use App\Repositories\Contracts\SummaryRepository;
use App\Support\PaperId;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Páginas HTML (Blade). La lógica vive en las Actions; aquí solo se prepara la vista.
 */
class PageController extends Controller
{
    /** Temas rápidos del buscador (F3). */
    public const TOPICS = [
        'machine learning in education' => 'Machine learning',
        'climate change health impact' => 'Cambio climático',
        'cybersecurity artificial intelligence' => 'Ciberseguridad',
    ];

    public function __construct(private readonly SummaryRepository $summaries) {}

    public function search(): View
    {
        return view('pages.search', ['topics' => self::TOPICS]);
    }

    public function library(Request $request): View
    {
        $query = is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 200)) : '';
        $error = null;

        try {
            $items = $this->summaries->list((int) config('codice.library.page_size', 100), $query);
        } catch (StorageUnavailableException $e) {
            report($e);
            $items = [];
            $error = 'No se pudo conectar con la base de datos de la biblioteca. Intenta de nuevo en unos minutos.';
        }

        return view('pages.library', ['items' => $items, 'query' => $query, 'error' => $error]);
    }

    public function upload(): View
    {
        return view('pages.upload', ['maxMb' => intdiv((int) config('codice.pdf.upload_max_kb', 51200), 1024)]);
    }

    public function chat(string $paperId, ArticleTextRepository $texts): Response
    {
        $summary = $this->summaries->find($paperId);
        $hasText = $summary !== null && $texts->find($paperId) !== null;

        return response()->view('pages.chat', [
            'paperId' => $paperId,
            'summary' => $summary,
            'hasText' => $hasText,
            'prompts' => AnswerArticleQuestion::PROMPTS,
        ], $summary === null ? 404 : 200);
    }

    public function compare(Request $request): View
    {
        $ids = $request->input('paperIds', []);
        $ids = is_string($ids) ? explode(',', $ids) : (array) $ids;
        $ids = array_slice(array_values(array_filter(
            array_map(fn ($id) => is_scalar($id) ? trim((string) $id) : '', $ids),
            [PaperId::class, 'isValid'],
        )), 0, 10);

        return view('pages.compare', ['docs' => $this->summaries->findMany($ids)]);
    }
}
