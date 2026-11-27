<?php

use App\Actions\AnswerArticleQuestion;
use App\Actions\CompareArticles;
use App\Actions\DeleteSummary;
use App\Actions\SearchPapers;
use App\Actions\SummarizeAbstract;
use App\Actions\SummarizeArticle;
use App\Actions\SummarizeUploadedPdf;
use App\Data\ArticleText;
use App\Enums\TextOrigin;
use App\Exceptions\AiException;
use App\Exceptions\NotFoundException;
use App\Exceptions\StorageUnavailableException;
use App\Repositories\Contracts\SummaryRepository;
use App\Services\Pdf\PdfSectionExtractor;
use App\Services\Pdf\PdfTextExtractor;
use App\Support\PaperId;
use App\Support\Text;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\Http;

function articlePdf(): string
{
    $section = fn (string $h, string $w) => "<h2>{$h}</h2><p>".str_repeat("{$w} del estudio sobre educación y aprendizaje. ", 60).'</p>';

    $dompdf = new Dompdf;
    $dompdf->loadHtml('<html><body><h1>Estudio de prueba</h1>'
        .$section('Introducción', 'Contexto')
        .$section('Metodología', 'Método')
        .$section('Resultados', 'Hallazgo')
        .$section('Conclusiones', 'Conclusión')
        .'</body></html>', 'UTF-8');
    $dompdf->render();

    return (string) $dompdf->output();
}

describe('SearchPapers', function () {
    it('filtra resultados sin abstract, PDF ni URL y muestra como máximo 10', function () {
        config(['codice.search.semantic_scholar.api_key' => 'k']);
        $data = [['paperId' => 'vacio', 'title' => 'Sin nada']];
        for ($i = 0; $i < 14; $i++) {
            $data[] = ['paperId' => "p{$i}", 'title' => "Artículo {$i}", 'abstract' => 'abs'];
        }
        Http::fake(['api.semanticscholar.org/*' => Http::response(['data' => $data])]);

        $result = app(SearchPapers::class)('educación');

        expect($result->count())->toBe(10)->and($result->papers[0]->paperId)->toBe('p0');
    });
});

describe('SummarizeAbstract', function () {
    it('recorta el abstract a 5 000 caracteres y usa el prompt de 4 apartados', function () {
        $ai = $this->fakeAi('1. Resumen breve');

        expect(app(SummarizeAbstract::class)(str_repeat('a', 6000)))->toBe('1. Resumen breve')
            ->and($ai->lastPrompt())->toContain('4. Por qué podría ser útil')
            ->and(substr_count($ai->lastPrompt(), 'a'))->toBeLessThan(5100);
    });

    it('rechaza abstracts vacíos', function () {
        $this->fakeAi();
        expect(fn () => app(SummarizeAbstract::class)("  \0 "))->toThrow(InvalidArgumentException::class);
    });
});

describe('SummarizeArticle', function () {
    beforeEach(function () {
        $this->fakeDns();
        Http::fake(['pub.example/*' => Http::response(articlePdf(), 200, ['Content-Type' => 'application/pdf'])]);
    });

    it('descarga, resume con temperatura 0.2 y guarda resumen y texto con id estable', function () {
        $ai = $this->fakeAi('RESUMEN COMPLETO');

        $result = app(SummarizeArticle::class)('Estudio', 'https://pub.example/a.pdf', sourcePaperId: 'abc123');

        expect($result->paperId)->toBe('s2:abc123')
            ->and($result->summary)->toBe('RESUMEN COMPLETO')
            ->and($result->source())->toBe('OpenAI + MongoDB')
            ->and($ai->calls[0]['temperature'])->toBe(0.2)
            ->and($ai->lastPrompt())->toContain('### Metodología')
            ->and($this->summaries()->find('s2:abc123')->summary)->toBe('RESUMEN COMPLETO')
            ->and($this->texts()->find('s2:abc123')->origin)->toBe(TextOrigin::Search)
            ->and($this->texts()->find('s2:abc123')->fullText)->toContain('Hallazgo');
    });

    it('responde desde la caché por id estable SIN descargar el PDF (B1)', function () {
        $this->summaries()->save('s2:abc123', 'Estudio', 'YA GUARDADO');
        $ai = $this->fakeAi();

        $result = app(SummarizeArticle::class)('Estudio', 'https://pub.example/a.pdf', sourcePaperId: 'abc123');

        expect($result->fromCache)->toBeTrue()
            ->and($result->source())->toBe('MongoDB')
            ->and($result->summary)->toBe('YA GUARDADO')
            ->and($ai->calls)->toBe([]);
        Http::assertNothingSent();
    });

    it('encuentra resúmenes guardados por la versión legada (id md5)', function () {
        // Se calcula el id legado exactamente como lo haría procesar_articulo.php.
        $text = Text::normalize(app(PdfTextExtractor::class)->extractFromBinary(articlePdf()));
        $legacyId = PaperId::legacy('Estudio', app(PdfSectionExtractor::class)->buildContext($text, 'Abs'));
        $this->summaries()->save($legacyId, 'Estudio', 'RESUMEN LEGADO');
        $ai = $this->fakeAi();

        $result = app(SummarizeArticle::class)('Estudio', 'https://pub.example/a.pdf', abstract: 'Abs', sourcePaperId: 'abc123');

        expect($result->paperId)->toBe($legacyId)
            ->and($result->summary)->toBe('RESUMEN LEGADO')
            ->and($ai->calls)->toBe([]);
    });

    it('usa el id legado si la fuente no trae paperId', function () {
        $this->fakeAi('R');

        expect(app(SummarizeArticle::class)('Estudio', 'https://pub.example/a.pdf')->paperId)
            ->toStartWith(PaperId::LEGACY_PREFIX);
    });

    it('devuelve el resumen aunque MongoDB falle al guardar', function () {
        $this->fakeAi('R');
        $this->app->instance(SummaryRepository::class, Mockery::mock(SummaryRepository::class, function ($m) {
            $m->shouldReceive('find')->andThrow(new StorageUnavailableException('caído'));
            $m->shouldReceive('save')->andThrow(new StorageUnavailableException('caído'));
        }));

        $result = app(SummarizeArticle::class)('Estudio', 'https://pub.example/a.pdf', sourcePaperId: 'x1');

        expect($result->summary)->toBe('R')
            ->and($result->stored)->toBeFalse()
            ->and($result->source())->toBe('OpenAI')
            ->and($result->storageError)->toBe('caído');
    });

    it('propaga errores de la IA', function () {
        $this->fakeAi(new AiException('La IA respondió con HTTP 429', 429));

        expect(fn () => app(SummarizeArticle::class)('Estudio', 'https://pub.example/a.pdf'))->toThrow(AiException::class);
    });
});

describe('SummarizeUploadedPdf', function () {
    it('usa el nombre del archivo como título y el id legado; la segunda vez sale de caché', function () {
        $ai = $this->fakeAi('RESUMEN PDF');
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, articlePdf());

        $first = app(SummarizeUploadedPdf::class)($path, 'Mi artículo.pdf');
        $second = app(SummarizeUploadedPdf::class)($path, 'Mi artículo.pdf');
        @unlink($path);

        expect($first->title)->toBe('Mi artículo')
            ->and($first->paperId)->toStartWith(PaperId::LEGACY_PREFIX)
            ->and($first->fromCache)->toBeFalse()
            ->and($second->fromCache)->toBeTrue()
            ->and($second->paperId)->toBe($first->paperId)
            ->and($ai->calls)->toHaveCount(1)
            ->and($ai->calls[0]['temperature'])->toBe(0.25)
            ->and($this->texts()->find($first->paperId)->origin)->toBe(TextOrigin::Upload);
    });
});

describe('AnswerArticleQuestion', function () {
    it('usa fragmentos del texto completo según el tipo', function () {
        $this->summaries()->save('p1', 'Artículo', 'Resumen corto');
        $this->texts()->save(new ArticleText('p1', 'Artículo',
            str_repeat('relleno ', 800).'La metodología fue un estudio cuasi experimental con 120 alumnos. '.str_repeat('otro ', 800)));
        $ai = $this->fakeAi('**Metodología** detallada');

        $answer = app(AnswerArticleQuestion::class)('p1', 'metodologia', 'Detállame la metodología del artículo');

        expect($answer)->toBe(['answer' => '**Metodología** detallada', 'usesFullText' => true])
            ->and($ai->lastPrompt())->toContain('cuasi experimental')
            ->and($ai->lastPrompt())->toContain('Tipo de análisis solicitado: metodologia');
    });

    it('usa el resumen si no hay texto guardado y normaliza tipos desconocidos', function () {
        $this->summaries()->save('p2', 'Artículo', 'Solo resumen disponible');
        $ai = $this->fakeAi('ok');

        $answer = app(AnswerArticleQuestion::class)('p2', '<script>', '');

        expect($answer['usesFullText'])->toBeFalse()
            ->and($ai->lastPrompt())->toContain('Tipo de análisis solicitado: general')
            ->and($ai->lastPrompt())->toContain("Fragmentos relevantes del texto legible del artículo:\nSolo resumen disponible");
    });

    it('lanza 404 si no existe el resumen', function () {
        $this->fakeAi();
        expect(fn () => app(AnswerArticleQuestion::class)('nada'))->toThrow(NotFoundException::class);
    });

    it('extrae como máximo 8 fragmentos deduplicados y respeta el límite total', function () {
        $text = str_repeat('Los resultados muestran mejoras. '.str_repeat('x ', 1500), 20);
        $fragments = AnswerArticleQuestion::fragments($text, 'resultados', 16000);

        expect(substr_count($fragments, '--- FRAGMENTO ---'))->toBeLessThanOrEqual(7)
            ->and(mb_strlen($fragments))->toBeLessThanOrEqual(16000)
            ->and(AnswerArticleQuestion::fragments('', 'simple'))->toBe('');
    });
});

describe('CompareArticles', function () {
    it('compara 2 o más artículos en el orden elegido', function () {
        $this->summaries()->save('a', 'Uno', 'Resumen uno');
        $this->summaries()->save('b', 'Dos', 'Resumen dos');
        $ai = $this->fakeAi('| Artículo | Tema central |');

        expect(app(CompareArticles::class)(['b', 'a']))->toBe('| Artículo | Tema central |')
            ->and($ai->lastPrompt())->toContain("ARTÍCULO 1\nTítulo: Dos");
    });

    it('exige al menos 2 artículos con resumen', function () {
        $this->summaries()->save('a', 'Uno', 'Resumen uno');
        $this->fakeAi();

        expect(fn () => app(CompareArticles::class)(['a', 'inexistente']))->toThrow(InvalidArgumentException::class);
    });
});

describe('DeleteSummary', function () {
    it('borra resumen y texto e informa cada parte (B5)', function () {
        $this->summaries()->save('d', 'T', 'R');
        $this->texts()->save(new ArticleText('d', 'T', 'texto'));

        expect(app(DeleteSummary::class)('d'))->toBe(['summary' => true, 'text' => true])
            ->and(app(DeleteSummary::class)('d'))->toBe(['summary' => false, 'text' => false]);
    });
});
