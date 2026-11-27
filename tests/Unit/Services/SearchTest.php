<?php

use App\Exceptions\SearchException;
use App\Services\Search\OpenAlexClient;
use App\Services\Search\ScholarlySearch;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function s2Payload(): array
{
    return ['data' => [
        [
            'paperId' => 'abc123',
            'title' => 'Deep learning for education',
            'authors' => [['authorId' => '1', 'name' => 'Ana López'], ['name' => '']],
            'year' => 2024,
            'abstract' => 'An abstract.',
            'url' => 'https://www.semanticscholar.org/paper/abc123',
            'openAccessPdf' => ['url' => 'https://example.org/a.pdf', 'status' => 'GREEN'],
            'citationCount' => 12,
            'venue' => 'Journal X',
            'externalIds' => ['DOI' => '10.1000/xyz', 'CorpusId' => 99],
        ],
        ['paperId' => 'sin-titulo', 'title' => ''],
    ]];
}

function openAlexPayload(): array
{
    return ['results' => [[
        'id' => 'https://openalex.org/W42',
        'doi' => 'https://doi.org/10.5555/oa',
        'display_name' => 'Respaldo <i>OpenAlex</i>',
        'publication_year' => 2023,
        'authorships' => [['author' => ['display_name' => 'Luis Pérez']]],
        'abstract_inverted_index' => ['mundo' => [1], 'Hola' => [0], 'otra' => [2], 'vez' => [3]],
        'primary_location' => ['landing_page_url' => 'https://pub.example/oa', 'source' => ['display_name' => 'Revista OA']],
        'best_oa_location' => ['pdf_url' => 'https://pub.example/oa.pdf'],
        'cited_by_count' => 7,
    ]]];
}

beforeEach(function () {
    config([
        'codice.search.semantic_scholar.api_key' => 'test-key',
        'codice.search.contact_email' => 'contacto@example.org',
    ]);
});

it('mapea Semantic Scholar al contrato JSON legado', function () {
    Http::fake(['api.semanticscholar.org/*' => Http::response(s2Payload())]);

    $result = app(ScholarlySearch::class)->search('deep learning', 15);
    $paper = $result->papers[0]->toArray();

    expect($result->source)->toBe('Semantic Scholar')
        ->and($result->papers)->toHaveCount(1)
        ->and($paper['paperId'])->toBe('abc123')
        ->and($paper['authors'])->toBe([['name' => 'Ana López']])
        ->and($paper['openAccessPdf'])->toBe(['url' => 'https://example.org/a.pdf'])
        ->and((array) $paper['externalIds'])->toBe(['DOI' => '10.1000/xyz', 'CorpusId' => '99'])
        ->and($result->papers[0]->doi())->toBe('10.1000/xyz');

    Http::assertSent(fn (Request $r) => $r->hasHeader('x-api-key', 'test-key')
        && $r['query'] === 'deep learning' && (int) $r['limit'] === 15);
});

it('usa OpenAlex como respaldo cuando Semantic Scholar devuelve 429', function () {
    Http::fake([
        'api.semanticscholar.org/*' => Http::response(['message' => 'Too Many Requests'], 429),
        'api.openalex.org/*' => Http::response(openAlexPayload()),
    ]);

    $result = app(ScholarlySearch::class)->search('educación');
    $paper = $result->papers[0];

    expect($result->source)->toBe('OpenAlex')
        ->and($result->fallback)->toBeTrue()
        ->and($result->notice)->not->toBeNull()
        ->and($paper->paperId)->toBe('oa:W42')
        ->and($paper->title)->toBe('Respaldo OpenAlex')
        ->and($paper->abstract)->toBe('Hola mundo otra vez')
        ->and($paper->pdfUrl)->toBe('https://pub.example/oa.pdf')
        ->and($paper->doi())->toBe('10.5555/oa')
        ->and($paper->venue)->toBe('Revista OA');

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'openalex') && $r['mailto'] === 'contacto@example.org');
});

it('usa OpenAlex directamente si no hay API key de Semantic Scholar', function () {
    config(['codice.search.semantic_scholar.api_key' => '']);
    Http::fake(['api.openalex.org/*' => Http::response(openAlexPayload())]);

    expect(app(ScholarlySearch::class)->search('x')->source)->toBe('OpenAlex');
    Http::assertSentCount(1);
});

it('no usa respaldo ante errores no transitorios', function () {
    Http::fake(['api.semanticscholar.org/*' => Http::response(['message' => 'bad'], 400)]);

    expect(fn () => app(ScholarlySearch::class)->search('x'))
        ->toThrow(SearchException::class, 'Semantic Scholar respondió con HTTP 400.');
    Http::assertSentCount(1);
});

it('propaga 429 si ambas fuentes fallan', function () {
    Http::fake([
        'api.semanticscholar.org/*' => Http::response([], 429),
        'api.openalex.org/*' => Http::response([], 503),
    ]);

    try {
        app(ScholarlySearch::class)->search('x');
        $this->fail('Debía lanzar excepción');
    } catch (SearchException $e) {
        expect($e->status)->toBe(429);
    }
});

it('cachea los resultados por consulta', function () {
    Http::fake(['api.semanticscholar.org/*' => Http::response(s2Payload())]);
    $search = app(ScholarlySearch::class);

    $search->search('Deep  Learning', 10);
    $again = $search->search('deep learning', 10);

    expect($again->papers[0]->title)->toBe('Deep learning for education');
    Http::assertSentCount(1);
});

it('rechaza consultas vacías y limita el número de resultados', function () {
    Http::fake(['api.semanticscholar.org/*' => Http::response(['data' => []])]);

    expect(fn () => app(ScholarlySearch::class)->search('   '))->toThrow(SearchException::class);

    app(ScholarlySearch::class)->search('x', 500);
    Http::assertSent(fn (Request $r) => (int) $r['limit'] === 20);
});

it('reconstruye abstracts de OpenAlex y limpia DOIs', function () {
    expect(OpenAlexClient::rebuildAbstract(null))->toBe('')
        ->and(OpenAlexClient::rebuildAbstract(['b' => [1, 3], 'a' => [0, 2]]))->toBe('a b a b')
        ->and(OpenAlexClient::stripDoi('https://dx.doi.org/10.1/abc'))->toBe('10.1/abc');
});
