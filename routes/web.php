<?php

use App\Http\Controllers\Api\AbstractSummaryController;
use App\Http\Controllers\Api\ArticlePdfController;
use App\Http\Controllers\Api\ArticleSummaryController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\CompareController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\SummaryController;
use App\Http\Controllers\Web\DownloadController;
use App\Http\Controllers\Web\LegacyRedirectController;
use App\Http\Controllers\Web\PageController;
use App\Http\Middleware\EnsureAdminToken;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas de Códice IA
|--------------------------------------------------------------------------
| Todas usan el grupo "web" (sesión en cookie cifrada + CSRF), también las de /api, porque
| las consume el propio frontend del mismo origen (hallazgo S6).
*/

Route::pattern('paperId', '[A-Za-z0-9_.:\-]{1,200}');

// --- Páginas ---------------------------------------------------------------
Route::controller(PageController::class)->group(function () {
    Route::get('/', 'search')->name('home');
    Route::get('/biblioteca', 'library')->name('library');
    Route::get('/subir-pdf', 'upload')->name('upload');
    Route::get('/articulos/{paperId}/chat', 'chat')->name('articles.chat');
    Route::match(['get', 'post'], '/comparar', 'compare')->name('compare');
});

// Páginas informativas.
Route::view('/acerca-de', 'pages.legal.about')->name('about');
Route::view('/privacidad', 'pages.legal.privacy')->name('privacy');
Route::view('/terminos', 'pages.legal.terms')->name('terms');

Route::get('/resumenes/{paperId}/descargar/{format}', DownloadController::class)
    ->where('format', 'txt|pdf|word|docx')
    ->name('summaries.download');

// --- API JSON del frontend -------------------------------------------------
Route::prefix('api')->name('api.')->group(function () {
    Route::get('/search', SearchController::class)->middleware('throttle:search')->name('search');

    Route::middleware('throttle:ai')->group(function () {
        Route::post('/abstract-summary', AbstractSummaryController::class)->name('abstract-summary');
        Route::post('/articles/summary', [ArticleSummaryController::class, 'fromSearch'])->name('articles.summary');
        Route::post('/articles/pdf', ArticlePdfController::class)->name('articles.pdf');
        Route::post('/pdf-summary', [ArticleSummaryController::class, 'fromUpload'])->name('pdf-summary');
        Route::post('/articles/{paperId}/chat', ChatController::class)->name('articles.chat');
        Route::post('/compare', CompareController::class)->name('compare');
    });

    Route::delete('/summaries/{paperId}', [SummaryController::class, 'destroy'])
        ->middleware(EnsureAdminToken::class)
        ->name('summaries.destroy');
});

// --- URLs de la versión legada (301 para no romper enlaces ni marcadores) ---
Route::controller(LegacyRedirectController::class)->group(function () {
    Route::get('/index.html', 'home');
    Route::get('/index.php', 'home');
    Route::get('/biblioteca.php', 'library');
    Route::get('/subir_pdf.php', 'upload');
    Route::get('/chatbot_articulo.php', 'chat');
    Route::match(['get', 'post'], '/comparar_articulos.php', 'compare');
    Route::get('/descargar_formato.php', 'download');
    Route::get('/descargar_resumen.php', 'downloadTxt');
});
