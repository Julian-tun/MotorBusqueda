<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\PaperId;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Redirecciones 301 desde las URLs de la versión legada (index.html, biblioteca.php, …).
 */
class LegacyRedirectController extends Controller
{
    public function home(): RedirectResponse
    {
        return redirect()->route('home', status: 301);
    }

    public function library(Request $request): RedirectResponse
    {
        return redirect()->route('library', array_filter(['q' => $this->scalar($request, 'q')]), 301);
    }

    public function upload(): RedirectResponse
    {
        return redirect()->route('upload', status: 301);
    }

    public function chat(Request $request): RedirectResponse
    {
        $paperId = $this->scalar($request, 'paperId');

        return PaperId::isValid($paperId)
            ? redirect()->route('articles.chat', $paperId, 301)
            : redirect()->route('library', status: 301);
    }

    public function compare(Request $request): RedirectResponse
    {
        $ids = $request->input('paperIds', []);
        $ids = is_string($ids) ? explode(',', $ids) : (array) $ids;
        $ids = array_values(array_filter(array_map(fn ($id) => trim((string) $id), $ids), [PaperId::class, 'isValid']));

        return redirect()->route('compare', $ids === [] ? [] : ['paperIds' => $ids], 301);
    }

    public function download(Request $request): RedirectResponse
    {
        $format = strtolower($this->scalar($request, 'formato') ?: 'txt');

        return $this->toDownload($this->scalar($request, 'paperId'), in_array($format, ['txt', 'pdf', 'word', 'docx'], true) ? $format : 'txt');
    }

    public function downloadTxt(Request $request): RedirectResponse
    {
        return $this->toDownload($this->scalar($request, 'paperId'), 'txt');
    }

    private function toDownload(string $paperId, string $format): RedirectResponse
    {
        abort_unless(PaperId::isValid($paperId), 404, 'No llegó un paperId válido.');

        return redirect()->route('summaries.download', [$paperId, $format], 301);
    }

    private function scalar(Request $request, string $key): string
    {
        $value = $request->query($key, $request->input($key, ''));

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
