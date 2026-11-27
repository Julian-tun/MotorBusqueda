<?php

use App\Data\ArticleText;
use App\Exceptions\AiException;
use App\Exceptions\StorageUnavailableException;
use App\Repositories\Contracts\SummaryRepository;
use Dompdf\Dompdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

function samplePdf(): string
{
    $dompdf = new Dompdf;
    $dompdf->loadHtml('<h1>Introducción</h1><p>'.str_repeat('Texto académico de prueba con resultados. ', 80).'</p>');
    $dompdf->render();

    return (string) $dompdf->output();
}

describe('GET /api/search', function () {
    it('devuelve el contrato JSON del legado', function () {
        config(['codice.search.semantic_scholar.api_key' => 'k']);
        Http::fake(['api.semanticscholar.org/*' => Http::response(['data' => [
            ['paperId' => 'p1', 'title' => 'Uno', 'abstract' => 'A', 'openAccessPdf' => ['url' => 'https://x/a.pdf']],
        ]])]);

        $this->getJson('/api/search?query=ia')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('source', 'Semantic Scholar')
            ->assertJsonPath('data.0.paperId', 'p1')
            ->assertJsonPath('data.0.openAccessPdf.url', 'https://x/a.pdf');
    });

    it('filtra solo artículos de acceso abierto y pone primero los que traen PDF', function () {
        config(['codice.search.semantic_scholar.api_key' => 'k']);
        Http::fake(['api.semanticscholar.org/*' => Http::response(['data' => [
            ['paperId' => 'sin', 'title' => 'Sin PDF', 'abstract' => 'A', 'url' => 'https://x/sin'],
            ['paperId' => 'con', 'title' => 'Con PDF', 'abstract' => 'A', 'openAccessPdf' => ['url' => 'https://x/a.pdf']],
        ]])]);

        $this->getJson('/api/search?query=ia&abierto=1')
            ->assertOk()
            ->assertJsonPath('openAccess', true)
            ->assertJsonPath('data.0.paperId', 'con');

        Http::assertSent(fn ($r) => str_contains($r->url(), 'openAccessPdf='));
    });

    it('usa el filtro de acceso abierto de OpenAlex', function () {
        config(['codice.search.semantic_scholar.api_key' => '']);
        Http::fake(['api.openalex.org/*' => Http::response(['results' => []])]);

        $this->getJson('/api/search?query=ia&abierto=1')->assertOk();

        Http::assertSent(fn ($r) => str_contains(urldecode($r->url()), 'open_access.is_oa:true'));
    });

    it('acepta el parámetro legado q y valida la consulta', function () {
        config(['codice.search.semantic_scholar.api_key' => 'k']);
        Http::fake(['api.semanticscholar.org/*' => Http::response(['data' => []])]);

        $this->getJson('/api/search?q=ia')->assertOk();
        $this->getJson('/api/search')->assertStatus(422)->assertJsonPath('error', 'Escribe un tema de búsqueda.');
    });

    it('limita la tasa de búsquedas por IP con mensaje en español', function () {
        config(['codice.security.rate_limit_search' => 2, 'codice.search.semantic_scholar.api_key' => 'k']);
        Http::fake(['api.semanticscholar.org/*' => Http::response(['data' => []])]);

        $this->getJson('/api/search?query=a')->assertOk();
        $this->getJson('/api/search?query=b')->assertOk();
        $this->getJson('/api/search?query=c')
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJson(fn ($json) => $json->where('error', fn ($e) => str_starts_with($e, 'Demasiadas solicitudes')));
    });

    it('traduce los errores del proveedor a {error, details}', function () {
        config(['codice.search.semantic_scholar.api_key' => 'k']);
        Http::fake([
            'api.semanticscholar.org/*' => Http::response(['message' => 'Forbidden'], 403),
        ]);

        $this->getJson('/api/search?query=x')
            ->assertStatus(502)
            ->assertExactJson(['error' => 'Semantic Scholar respondió con HTTP 403.', 'details' => 'Forbidden']);
    });
});

describe('POST /api/abstract-summary', function () {
    it('resume el abstract', function () {
        $this->fakeAi('1. Resumen breve');

        $this->postJson('/api/abstract-summary', ['abstract' => 'Un abstract'])
            ->assertOk()->assertExactJson(['resumen' => '1. Resumen breve']);
    });

    it('valida y propaga errores de la IA', function () {
        $this->fakeAi(new AiException('La IA respondió con HTTP 401', 401, 'Invalid API key'));

        $this->postJson('/api/abstract-summary', [])->assertStatus(422)->assertJsonPath('error', 'No llegó el abstract para resumir.');
        $this->postJson('/api/abstract-summary', ['abstract' => 'x'])
            ->assertStatus(401)->assertExactJson(['error' => 'La IA respondió con HTTP 401', 'details' => 'Invalid API key']);
    });

    it('limita la tasa de llamadas a IA', function () {
        config(['codice.security.rate_limit_ai' => 1]);
        $this->fakeAi('ok');

        $this->postJson('/api/abstract-summary', ['abstract' => 'x'])->assertOk();
        $this->postJson('/api/abstract-summary', ['abstract' => 'x'])->assertStatus(429);
    });
});

describe('POST /api/articles/summary', function () {
    it('descarga, resume y devuelve enlaces de descarga y chat', function () {
        $this->fakeDns();
        $this->fakeAi('RESUMEN');
        Http::fake(['pub.example/*' => Http::response(samplePdf(), 200, ['Content-Type' => 'application/pdf'])]);

        $this->postJson('/api/articles/summary', ['title' => 'Art', 'pdfUrl' => 'https://pub.example/a.pdf', 'paperId' => 'p1'])
            ->assertOk()
            ->assertJsonPath('paperId', 's2:p1')
            ->assertJsonPath('resumen', 'RESUMEN')
            ->assertJsonPath('fuente', 'OpenAI + MongoDB')
            ->assertJsonPath('descargas.pdf', '/resumenes/s2:p1/descargar/pdf')
            ->assertJsonPath('chatUrl', '/articulos/s2:p1/chat');
    });

    it('exige al menos una URL o DOI', function () {
        $this->postJson('/api/articles/summary', ['title' => 'x'])
            ->assertStatus(422)
            ->assertJsonPath('error', 'Este resultado no tiene PDF directo ni página del artículo para buscar el PDF.');
    });

    it('bloquea URLs internas (SSRF) con un error claro', function () {
        $this->fakeAi();
        Http::fake();

        $this->postJson('/api/articles/summary', ['pdfUrl' => 'http://169.254.169.254/latest/meta-data'])
            ->assertStatus(502)
            ->assertJsonPath('error', 'La editorial no permite descargar el texto completo de este artículo de forma automática.');
        Http::assertNothingSent();
    });

    it('resume el abstract y avisa cuando la editorial bloquea el texto completo', function () {
        $this->fakeDns();
        $this->fakeAi('RESUMEN DEL ABSTRACT');
        Http::fake(['pub.example/*' => Http::response('Forbidden', 403)]);

        $this->postJson('/api/articles/summary', [
            'title' => 'Art',
            'pdfUrl' => 'https://pub.example/a.pdf',
            'paperId' => 'p9',
            'abstract' => str_repeat('Este estudio analiza el efecto de la intervención. ', 8),
        ])
            ->assertOk()
            ->assertJsonPath('paperId', 's2:p9:abstract')
            ->assertJsonPath('resumen', 'RESUMEN DEL ABSTRACT')
            ->assertJsonPath('basadoEn', 'abstract')
            ->assertJsonPath('descargas.pdf', '/resumenes/s2:p9:abstract/descargar/pdf')
            ->assertJson(fn ($json) => $json->where('aviso', fn ($a) => str_contains($a, 'se basa en el abstract'))->etc());

        // Una segunda petición no vuelve a llamar a la IA: usa el resumen guardado.
        $this->postJson('/api/articles/summary', [
            'title' => 'Art', 'pdfUrl' => 'https://pub.example/a.pdf', 'paperId' => 'p9',
            'abstract' => str_repeat('Este estudio analiza el efecto de la intervención. ', 8),
        ])->assertOk()->assertJsonPath('cache', true)->assertJsonPath('basadoEn', 'abstract');
    });
});

describe('POST /api/articles/pdf', function () {
    it('entrega el PDF original como archivo descargable', function () {
        $this->fakeDns();
        Http::fake(['pub.example/*' => Http::response(samplePdf(), 200, ['Content-Type' => 'application/pdf'])]);

        $response = $this->post('/api/articles/pdf', ['title' => 'Mi artículo', 'pdfUrl' => 'https://pub.example/a.pdf'], ['Accept' => 'application/pdf']);

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="Mi_articulo.pdf"');
        expect($response->getContent())->toStartWith('%PDF');
    });

    it('busca otras copias abiertas en OpenAlex si la editorial bloquea', function () {
        $this->fakeDns();
        Http::fake([
            'doi.org/*' => Http::response('Forbidden', 403),
            'api.openalex.org/*' => Http::response(['ids' => [], 'locations' => [['pdf_url' => 'https://repo.example/p.pdf']]]),
            'repo.example/*' => Http::response(samplePdf(), 200, ['Content-Type' => 'application/pdf']),
        ]);

        $this->post('/api/articles/pdf', ['doi' => '10.1/x'])->assertOk()->assertHeader('X-Source-Url', 'https://repo.example/p.pdf');
    });

    it('explica cuando no hay copia abierta', function () {
        $this->fakeDns();
        Http::fake([
            'doi.org/*' => Http::response('Forbidden', 403),
            'api.openalex.org/*' => Http::response(['ids' => [], 'locations' => []]),
        ]);

        $this->postJson('/api/articles/pdf', ['doi' => '10.1/x'])
            ->assertStatus(502)
            ->assertJsonPath('error', 'No hay una copia del PDF de acceso abierto que se pueda descargar: la editorial la restringe.');
    });

    it('exige alguna fuente', function () {
        $this->postJson('/api/articles/pdf', ['title' => 'x'])->assertStatus(422);
    });
});

describe('POST /api/pdf-summary', function () {
    it('resume un PDF subido', function () {
        $this->fakeAi('RESUMEN PDF');
        $file = UploadedFile::fake()->createWithContent('Mi artículo.pdf', samplePdf());

        $this->post('/api/pdf-summary', ['pdfFile' => $file], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('titulo', 'Mi artículo')
            ->assertJsonPath('mongoGuardado', true);
    });

    it('rechaza archivos que no son PDF', function () {
        $file = UploadedFile::fake()->createWithContent('virus.exe', 'MZ binary');

        $this->post('/api/pdf-summary', ['pdfFile' => $file], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('error', 'El archivo debe ser un PDF.');
    });

    it('rechaza PDFs de más de 50 MB', function () {
        $file = UploadedFile::fake()->create('grande.pdf', 52000, 'application/pdf');

        $this->post('/api/pdf-summary', ['pdfFile' => $file], ['Accept' => 'application/json'])
            ->assertStatus(422);
    });
});

describe('POST /api/articles/{paperId}/chat', function () {
    it('responde con texto y HTML seguro', function () {
        $this->summaries()->save('s2:p1', 'Art', 'Resumen');
        $this->texts()->save(new ArticleText('s2:p1', 'Art', 'La metodología fue cualitativa.'));
        $this->fakeAi("### Metodología\n• <b>Cualitativa</b>");

        $this->postJson('/api/articles/s2:p1/chat', ['tipo' => 'metodologia', 'pregunta' => 'Detállame'])
            ->assertOk()
            ->assertJsonPath('usaTextoCompleto', true)
            ->assertJsonPath('respuestaHtml', '<div class="academic-content"><h4>Metodología</h4><div class="nice-bullet">&lt;b&gt;Cualitativa&lt;/b&gt;</div></div>');
    });

    it('devuelve 404 si no existe y valida el tipo', function () {
        $this->fakeAi();

        $this->postJson('/api/articles/nada/chat', [])->assertNotFound()->assertJsonPath('error', 'No se encontró el resumen del artículo.');
        $this->postJson('/api/articles/nada/chat', ['tipo' => 'hack'])->assertStatus(422);
        $this->postJson('/api/articles/a%20b/chat', [])->assertNotFound();
    });
});

describe('POST /api/compare', function () {
    it('compara artículos', function () {
        $this->summaries()->save('a', 'A', 'ra');
        $this->summaries()->save('b', 'B', 'rb');
        $this->fakeAi("| A | B |\n|---|---|\n| 1 | 2 |");

        $this->postJson('/api/compare', ['paperIds' => ['a', 'b']])
            ->assertOk()
            ->assertJsonPath('comparacion', "| A | B |\n|---|---|\n| 1 | 2 |")
            ->assertJson(fn ($json) => $json->where('comparacionHtml', fn ($h) => str_contains($h, '<table class="academic-table">'))->etc());
    });

    it('valida la lista de ids e impide inyección de operadores', function () {
        $this->postJson('/api/compare', ['paperIds' => 'a'])->assertStatus(422);
        $this->postJson('/api/compare', ['paperIds' => ['a']])->assertStatus(422);
        $this->postJson('/api/compare', ['paperIds' => [['$ne' => ''], 'b']])->assertStatus(422);
        $this->postJson('/api/compare', ['paperIds' => ['a', 'inexistente']])->assertStatus(422);
    });
});

describe('DELETE /api/summaries/{paperId}', function () {
    it('elimina sin token si ADMIN_TOKEN no está definido (compatibilidad)', function () {
        $this->summaries()->save('d', 'T', 'R');

        $this->deleteJson('/api/summaries/d')->assertOk()->assertJsonPath('eliminado.resumen', true);
        $this->deleteJson('/api/summaries/d')->assertNotFound();
    });

    it('exige X-Admin-Token cuando ADMIN_TOKEN está definido', function () {
        config(['codice.security.admin_token' => 'secreto']);
        $this->summaries()->save('d', 'T', 'R');

        $this->deleteJson('/api/summaries/d')->assertForbidden();
        $this->deleteJson('/api/summaries/d', [], ['X-Admin-Token' => 'otro'])->assertForbidden();
        $this->deleteJson('/api/summaries/d', [], ['X-Admin-Token' => 'secreto'])->assertOk();
    });
});

it('responde 503 con mensaje claro si MongoDB no está disponible', function () {
    $this->app->instance(SummaryRepository::class, Mockery::mock(SummaryRepository::class, function ($m) {
        $m->shouldReceive('findMany')->andThrow(new StorageUnavailableException('timeout'));
    }));
    $this->fakeAi();

    $this->postJson('/api/compare', ['paperIds' => ['a', 'b']])
        ->assertStatus(503)
        ->assertExactJson(['error' => 'La base de datos no está disponible en este momento. Intenta de nuevo en unos minutos.']);
});

describe('Descargas', function () {
    it('descarga TXT, PDF y Word', function (string $format, string $type, string $ext) {
        $this->summaries()->save('s2:p1', 'Mi título', 'Resumen');

        $response = $this->get("/resumenes/s2:p1/descargar/{$format}")->assertOk();

        expect($response->headers->get('Content-Type'))->toStartWith($type)
            ->and($response->headers->get('Content-Disposition'))->toBe("attachment; filename=\"Mi_titulo.{$ext}\"");
    })->with([
        ['txt', 'text/plain', 'txt'],
        ['pdf', 'application/pdf', 'pdf'],
        ['word', 'application/vnd.openxmlformats', 'docx'],
    ]);

    it('devuelve 404 para resúmenes o formatos inexistentes', function () {
        $this->get('/resumenes/nada/descargar/txt')->assertNotFound();
        $this->summaries()->save('x', 'T', 'R');
        $this->get('/resumenes/x/descargar/exe')->assertNotFound();
    });
});

describe('Redirecciones del legado', function () {
    it('redirige con 301', function (string $from, string $to) {
        $this->get($from)->assertStatus(301)->assertRedirect($to);
    })->with([
        ['/index.html', '/'],
        ['/biblioteca.php?q=salud', '/biblioteca?q=salud'],
        ['/subir_pdf.php', '/subir-pdf'],
        ['/chatbot_articulo.php?paperId=pdf_upload_sections_v1_abc', '/articulos/pdf_upload_sections_v1_abc/chat'],
        ['/chatbot_articulo.php?paperId=%3Cscript%3E', '/biblioteca'],
        ['/comparar_articulos.php?paperIds=a,b', '/comparar?paperIds%5B0%5D=a&paperIds%5B1%5D=b'],
        ['/descargar_formato.php?paperId=abc&formato=word', '/resumenes/abc/descargar/word'],
        ['/descargar_formato.php?paperId=abc&formato=exe', '/resumenes/abc/descargar/txt'],
        ['/descargar_resumen.php?paperId=abc', '/resumenes/abc/descargar/txt'],
    ]);

    it('ya no expone phpinfo', function () {
        $this->get('/info.php')->assertNotFound();
    });
});
