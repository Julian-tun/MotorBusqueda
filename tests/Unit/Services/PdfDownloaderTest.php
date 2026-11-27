<?php

use App\Exceptions\PdfException;
use App\Services\Pdf\PdfDownloader;
use App\Support\UrlGuard;
use Illuminate\Support\Facades\Http;

const FAKE_PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";

beforeEach(function () {
    // Todos los dominios de prueba resuelven a una IP pública, salvo "privado.example".
    $this->app->instance(UrlGuard::class, new UrlGuard(
        fn (string $host) => $host === 'privado.example' ? ['10.1.2.3'] : ['93.184.216.34'],
    ));
});

it('descarga un PDF directo y limpia basura previa a la cabecera', function () {
    Http::fake(['pub.example/a.pdf' => Http::response("\xEF\xBB\xBF".FAKE_PDF, 200, ['Content-Type' => 'application/pdf'])]);

    $result = app(PdfDownloader::class)->download('https://pub.example/a.pdf');

    expect($result['binary'])->toStartWith('%PDF')->and($result['url'])->toBe('https://pub.example/a.pdf');
});

it('encuentra el PDF dentro de la página HTML (citation_pdf_url)', function () {
    Http::fake([
        'pub.example/article/1' => Http::response(
            '<!doctype html><html><head><meta name="citation_pdf_url" content="/files/1.pdf"></head></html>',
            200, ['Content-Type' => 'text/html'],
        ),
        'pub.example/files/1.pdf' => Http::response(FAKE_PDF, 200, ['Content-Type' => 'application/pdf']),
    ]);

    $result = app(PdfDownloader::class)->download('', 'https://pub.example/article/1');

    expect($result['url'])->toBe('https://pub.example/files/1.pdf');
});

it('sigue redirecciones validando cada salto', function () {
    Http::fake([
        'doi.org/*' => Http::response('', 302, ['Location' => 'https://pub.example/final.pdf']),
        'pub.example/final.pdf' => Http::response(FAKE_PDF),
    ]);

    expect(app(PdfDownloader::class)->download('', '', 'https://doi.org/10.1/x')['url'])
        ->toBe('https://pub.example/final.pdf');
});

it('no sigue redirecciones hacia la red interna (SSRF)', function () {
    Http::fake([
        'pub.example/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data']),
        '169.254.169.254/*' => Http::response(FAKE_PDF),
    ]);

    expect(fn () => app(PdfDownloader::class)->download('https://pub.example/x'))->toThrow(PdfException::class);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '169.254.169.254'));
});

it('rechaza URLs de dominios que resuelven a IPs privadas', function () {
    Http::fake();

    expect(fn () => app(PdfDownloader::class)->download('https://privado.example/a.pdf'))->toThrow(PdfException::class);
    Http::assertNothingSent();
});

it('prueba todos los candidatos y reporta cada error', function () {
    Http::fake([
        'pub.example/a.pdf' => Http::response('no', 404),
        'pub.example/page' => Http::response('<html>sin enlaces</html>', 200, ['Content-Type' => 'text/html']),
        'doi.org/*' => Http::response('texto', 200, ['Content-Type' => 'text/plain']),
    ]);

    try {
        app(PdfDownloader::class)->download('https://pub.example/a.pdf', 'https://pub.example/page', '10.1/x');
        $this->fail('Debía fallar');
    } catch (PdfException $e) {
        expect($e->status)->toBe(502)
            ->and($e->details)->toContain('https://pub.example/a.pdf => HTTP 404')
            ->and($e->details)->toContain('https://doi.org/10.1/x =>');
    }
});

it('rechaza archivos que superan el tamaño máximo', function () {
    config(['codice.pdf.max_download_bytes' => 10]);
    Http::fake(['pub.example/*' => Http::response(FAKE_PDF)]);

    expect(fn () => app(PdfDownloader::class)->download('https://pub.example/a.pdf'))->toThrow(PdfException::class);
});

it('exige al menos un candidato', function () {
    expect(fn () => app(PdfDownloader::class)->download())->toThrow(PdfException::class);
});

describe('utilidades portadas del legado', function () {
    it('construye candidatos sin duplicados', function () {
        expect(PdfDownloader::candidates('https://a/x.pdf', 'https://a/x.pdf', 'https://doi.org/10.1/abc'))
            ->toBe(['https://a/x.pdf', 'https://doi.org/10.1/abc']);
    });

    it('detecta enlaces de PDF en HTML', function (string $html, string $expected) {
        expect(PdfDownloader::findPdfInHtml($html, 'https://rev.example/index.php/r/article/view/401'))->toBe($expected);
    })->with([
        'meta invertido' => ['<meta content="https://cdn.example/p.pdf" name="citation_pdf_url">', 'https://cdn.example/p.pdf'],
        'href relativo' => ['<a href="files/doc.pdf?x=1&amp;y=2">x</a>', 'https://rev.example/index.php/r/article/view/files/doc.pdf?x=1&y=2'],
        'botón OJS' => ['<a class="obj_galley_link" href="/index.php/r/article/view/401/785"><span>PDF</span></a>', 'https://rev.example/index.php/r/article/view/401/785'],
        'protocolo relativo' => ['<iframe src="//cdn.example/v.pdf"></iframe>', 'https://cdn.example/v.pdf'],
        'javascript ignorado' => ['<a href="javascript:void(0)">PDF</a>', ''],
        'nada' => ['<p>hola</p>', ''],
    ]);
});
