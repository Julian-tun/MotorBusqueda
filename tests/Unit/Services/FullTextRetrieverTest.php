<?php

use App\Exceptions\PdfException;
use App\Services\FullText\EuropePmcClient;
use App\Services\FullText\FullTextRetriever;
use App\Services\Pdf\PdfDownloader;
use App\Services\Pdf\PdfTextExtractor;
use App\Support\UrlGuard;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const MINI_PDF = "%PDF-1.4\n%%EOF";

const JATS = <<<'XML'
<?xml version="1.0"?>
<!DOCTYPE article PUBLIC "-//NLM//DTD JATS (Z39.96) Journal Archiving and Interchange DTD v1.3 20210610//EN" "JATS-archivearticle1-3.dtd">
<article><front><article-meta><title-group><article-title>Vacuna de prueba</article-title></title-group>
<abstract><p>Resumen del estudio.</p></abstract></article-meta></front>
<body><sec><title>Introduction</title><p>Texto de la introducción con <xref>1</xref> referencia.</p>
<table-wrap><table><tr><td>NO_DEBE_APARECER</td></tr></table></table-wrap></sec>
<sec><title>Methods</title><p>Ensayo aleatorizado.</p></sec></body>
<back><ref-list><ref>Referencia ignorada</ref></ref-list></back></article>
XML;

beforeEach(function () {
    $this->app->instance(UrlGuard::class, new UrlGuard(fn () => ['93.184.216.34']));

    // Extractor falso: devuelve el binario como texto (evita depender de pdftotext en el test).
    $this->app->instance(PdfTextExtractor::class, new class extends PdfTextExtractor
    {
        public function extractFromBinary(string $binary): string
        {
            return 'TEXTO '.substr($binary, 0, 8);
        }
    });
});

describe('EuropePmcClient', function () {
    it('convierte JATS a texto con secciones y sin tablas ni bibliografía', function () {
        $text = EuropePmcClient::jatsToText(JATS);

        expect($text)->toContain("Vacuna de prueba\n\nAbstract\nResumen del estudio.")
            ->toContain("Introduction\nTexto de la introducción con 1 referencia.")
            ->toContain("Methods\nEnsayo aleatorizado.")
            ->not->toContain('NO_DEBE_APARECER')
            ->not->toContain('Referencia ignorada');
    });

    it('normaliza PMCID en varios formatos', function (string $input, ?string $expected) {
        expect(EuropePmcClient::normalizePmcid($input))->toBe($expected);
    })->with([
        ['PMC7745181', 'PMC7745181'],
        ['7745181', 'PMC7745181'],
        ['https://www.ncbi.nlm.nih.gov/pmc/articles/7745181', 'PMC7745181'],
        ['abc', null],
    ]);
});

describe('PdfDownloader', function () {
    it('reintenta como cliente académico cuando el sitio pide verificación anti-bots', function () {
        Http::fake(function (Request $request) {
            return str_starts_with($request->header('User-Agent')[0] ?? '', 'CodiceIA')
                ? Http::response(MINI_PDF, 200, ['Content-Type' => 'application/pdf'])
                : Http::response('<html><head><title>Client Challenge</title></head></html>', 200, ['Content-Type' => 'text/html']);
        });

        expect(app(PdfDownloader::class)->downloadFrom('https://pub.example/a.pdf')['binary'])->toStartWith('%PDF');
    });

    it('omite los sitios que exigen JavaScript', function () {
        Http::fake();

        expect(fn () => app(PdfDownloader::class)->downloadAny(['https://pmc.ncbi.nlm.nih.gov/articles/PMC1/pdf/']))
            ->toThrow(PdfException::class);
        Http::assertNothingSent();
    });

    it('detecta páginas de verificación', function () {
        expect(PdfDownloader::isChallenge('<html><title>Just a moment...</title>'))->toBeTrue()
            ->and(PdfDownloader::isChallenge('<html><title>Artículo</title>'))->toBeFalse();
    });
});

describe('FullTextRetriever', function () {
    it('usa la copia de arXiv y no visita la ficha de Semantic Scholar', function () {
        Http::fake(['arxiv.org/pdf/2101.00001' => Http::response(MINI_PDF, 200, ['Content-Type' => 'application/pdf'])]);

        $result = app(FullTextRetriever::class)->retrieve('', 'https://www.semanticscholar.org/paper/abc', '', '2101.00001');

        expect($result['origin'])->toBe('pdf')->and($result['url'])->toBe('https://arxiv.org/pdf/2101.00001');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'semanticscholar.org'));
    });

    it('recurre a Europe PMC cuando la editorial bloquea el PDF', function () {
        Http::fake([
            'doi.org/*' => Http::response('Forbidden', 403),
            'api.openalex.org/*' => Http::response(['ids' => ['pmcid' => 'https://www.ncbi.nlm.nih.gov/pmc/articles/123456'], 'locations' => []]),
            'www.ebi.ac.uk/*' => Http::response(str_replace('Ensayo aleatorizado.', str_repeat('Ensayo aleatorizado. ', 120), JATS)),
        ]);

        $result = app(FullTextRetriever::class)->retrieve('', '', '10.1000/xyz');

        expect($result['origin'])->toBe('europepmc')
            ->and($result['url'])->toBe('https://europepmc.org/article/PMC/PMC123456')
            ->and($result['text'])->toContain('Methods');
    });

    it('prueba las copias de repositorios que conoce OpenAlex', function () {
        Http::fake([
            'doi.org/*' => Http::response('Forbidden', 403),
            'api.openalex.org/*' => Http::response(['ids' => [], 'locations' => [['pdf_url' => 'https://repo.example/paper.pdf']]]),
            'www.ebi.ac.uk/*' => Http::response(['resultList' => ['result' => []]]),
            'repo.example/*' => Http::response(MINI_PDF, 200, ['Content-Type' => 'application/pdf']),
        ]);

        expect(app(FullTextRetriever::class)->retrieve('', '', '10.1000/xyz')['url'])->toBe('https://repo.example/paper.pdf');
    });

    it('explica el bloqueo cuando no hay ninguna copia abierta', function () {
        Http::fake([
            'doi.org/*' => Http::response('Forbidden', 403),
            'api.openalex.org/*' => Http::response(['ids' => [], 'locations' => []]),
            'www.ebi.ac.uk/*' => Http::response(['resultList' => ['result' => []]]),
        ]);

        expect(fn () => app(FullTextRetriever::class)->retrieve('', '', '10.1000/xyz'))
            ->toThrow(PdfException::class, 'La editorial no permite descargar el texto completo');
    });

    it('valida identificadores de arXiv', function (string $id, string $expected) {
        expect(FullTextRetriever::arxivPdf($id))->toBe($expected);
    })->with([
        ['2101.00001', 'https://arxiv.org/pdf/2101.00001'],
        ['arXiv:1904.08128v2', 'https://arxiv.org/pdf/1904.08128v2'],
        ['hep-th/9901001', 'https://arxiv.org/pdf/hep-th/9901001'],
        ['../../etc', ''],
    ]);
});
