<?php

use App\Data\SearchFilters;
use App\Services\Ai\QueryTranslator;
use Illuminate\Support\Facades\Http;

function s2Papers(): array
{
    return ['data' => [
        ['paperId' => 'viejo', 'title' => 'Viejo', 'abstract' => 'A', 'year' => 2001, 'citationCount' => 900, 'url' => 'https://x/1'],
        ['paperId' => 'nuevo', 'title' => 'Nuevo', 'abstract' => 'A', 'year' => 2024, 'citationCount' => 3, 'url' => 'https://x/2'],
        ['paperId' => 'medio', 'title' => 'Medio', 'abstract' => 'A', 'year' => 2015, 'citationCount' => 50, 'url' => 'https://x/3'],
    ]];
}

beforeEach(function () {
    config(['codice.search.semantic_scholar.api_key' => 'k']);
});

describe('SearchFilters', function () {
    it('normaliza el rango invertido y el orden desconocido', function () {
        $f = SearchFilters::make(false, 2024, 2019, 'raro');

        expect([$f->yearFrom, $f->yearTo, $f->sort])->toBe([2019, 2024, 'relevance'])
            ->and($f->semanticScholarYear())->toBe('2019-2024')
            ->and($f->openAlexYear())->toBe('publication_year:2019-2024');
    });

    it('arma rangos abiertos', function () {
        expect(SearchFilters::make(false, 2020)->semanticScholarYear())->toBe('2020-')
            ->and(SearchFilters::make(false, 2020)->openAlexYear())->toBe('publication_year:>2019')
            ->and(SearchFilters::make(false, null, 2010)->openAlexYear())->toBe('publication_year:<2011')
            ->and((new SearchFilters)->semanticScholarYear())->toBeNull();
    });
});

describe('GET /api/search con filtros', function () {
    it('mantiene el orden de relevancia por defecto', function () {
        Http::fake(['api.semanticscholar.org/*' => Http::response(s2Papers())]);

        $this->getJson('/api/search?query=ia')
            ->assertOk()
            ->assertJsonPath('data.0.paperId', 'viejo')
            ->assertJsonPath('filters.orden', 'relevance')
            ->assertJsonPath('searchedAs', null);
    });

    it('ordena por más recientes y por más citados', function () {
        Http::fake(['api.semanticscholar.org/*' => Http::response(s2Papers())]);

        $recent = $this->getJson('/api/search?query=ia&orden=recent')->assertOk()->json('data.*.paperId');
        $cited = $this->getJson('/api/search?query=ia&orden=cited')->assertOk()->json('data.*.paperId');

        expect($recent)->toBe(['nuevo', 'medio', 'viejo'])
            ->and($cited)->toBe(['viejo', 'medio', 'nuevo']);
    });

    it('envía el rango de años a Semantic Scholar', function () {
        Http::fake(['api.semanticscholar.org/*' => Http::response(['data' => []])]);

        $this->getJson('/api/search?query=ia&desde=2019&hasta=2024')->assertOk()->assertJsonPath('filters.desde', 2019);

        Http::assertSent(fn ($r) => str_contains(urldecode($r->url()), 'year=2019-2024'));
    });

    it('envía el rango de años a OpenAlex junto con el acceso abierto', function () {
        config(['codice.search.semantic_scholar.api_key' => '']);
        Http::fake(['api.openalex.org/*' => Http::response(['results' => []])]);

        $this->getJson('/api/search?query=ia&abierto=1&desde=2020')->assertOk();

        Http::assertSent(fn ($r) => str_contains(urldecode($r->url()), 'open_access.is_oa:true,has_abstract:true,type:article|review,publication_year:>2019'));
    });

    it('valida los filtros con mensajes en español', function () {
        $this->getJson('/api/search?query=ia&desde=1500')->assertStatus(422);
        $this->getJson('/api/search?query=ia&orden=azar')->assertStatus(422);
    });

    it('traduce al inglés las búsquedas en español cuando se pide', function () {
        config(['codice.openai.api_key' => 'sk-test']);
        Http::fake([
            'api.openai.com/*' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => '"type 2 diabetes in adolescents"']]]]),
            'api.semanticscholar.org/*' => Http::response(s2Papers()),
        ]);

        $this->getJson('/api/search?query='.urlencode('diabetes tipo 2 en adolescentes').'&traducir=1')
            ->assertOk()
            ->assertJsonPath('searchedAs', 'type 2 diabetes in adolescents');

        Http::assertSent(fn ($r) => str_contains($r->url(), 'semanticscholar') && str_contains(urldecode($r->url()), 'query=type 2 diabetes in adolescents'));
    });

    it('busca con la consulta original si la traducción falla', function () {
        config(['codice.openai.api_key' => 'sk-test', 'codice.openai.retries' => 0]);
        Http::fake([
            'api.openai.com/*' => Http::response(['error' => ['message' => 'caído']], 500),
            'api.semanticscholar.org/*' => Http::response(s2Papers()),
        ]);

        $this->getJson('/api/search?query='.urlencode('educación virtual').'&traducir=1')
            ->assertOk()
            ->assertJsonPath('searchedAs', null)
            ->assertJsonPath('total', 3);
    });
});

describe('QueryTranslator', function () {
    it('detecta consultas en español', function () {
        expect(QueryTranslator::looksSpanish('educación virtual'))->toBeTrue()
            ->and(QueryTranslator::looksSpanish('machine learning in education'))->toBeFalse()
            ->and(QueryTranslator::looksSpanish('impacto de la IA'))->toBeTrue();
    });

    it('no llama a la IA si la consulta ya está en inglés', function () {
        config(['codice.openai.api_key' => 'sk-test']);
        Http::fake();

        expect(app(QueryTranslator::class)->toEnglish('deep learning'))->toBeNull();
        Http::assertNothingSent();
    });
});

describe('Páginas informativas', function () {
    it('muestra acerca de, privacidad y términos enlazadas desde el pie', function (string $url, string $title) {
        $this->get($url)->assertOk()->assertSee($title)->assertSee('Términos de uso')->assertSee('/privacidad', false);
    })->with([
        ['/acerca-de', 'Acerca de Códice IA'],
        ['/privacidad', 'Aviso de privacidad'],
        ['/terminos', 'Términos de uso'],
    ]);
});
