<?php

use App\Exceptions\PdfException;
use App\Services\Pdf\PdfSectionExtractor;
use App\Services\Pdf\PdfTextExtractor;
use App\Support\PaperId;
use App\Support\Text;
use Dompdf\Dompdf;

use function Tests\Fixtures\Legacy\construirContextoImportante;
use function Tests\Fixtures\Legacy\normalizarTextoPdf;

require_once __DIR__.'/../../Fixtures/legacy_sections.php';

/**
 * Genera un artículo sintético determinista con encabezados, acentos y bibliografía.
 */
function syntheticArticle(int $seed, bool $headings = true, string $lang = 'es'): string
{
    mt_srand($seed);
    $words = ['investigación', 'análisis', 'educación', 'método', 'datos', 'resultado', 'niños', 'evaluación',
        'learning', 'model', 'school', 'significativo', 'p<0.05', 'muestra', 'diseño', 'cuantitativo', '(n=120)', 'año'];
    $paragraph = function (int $n) use ($words): string {
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $out[] = $words[mt_rand(0, count($words) - 1)];
            if (mt_rand(0, 9) === 0) {
                $out[] = mt_rand(0, 1) ? '.' : " ,\n";
            }
        }

        return ucfirst(implode(' ', $out)).'.';
    };

    $titles = $lang === 'es'
        ? ['Resumen', '1. Introducción', '2. Marco teórico', '3. Metodología', '4. Resultados', '5. Discusión', '6. Conclusiones', 'Referencias']
        : ['Abstract', '1 Introduction', '2 Related work', '3 Methods', '4 Results', '5 Discussion', '6 Conclusion', 'References'];

    $text = "Título del artículo\r\nAutores   varios\n\n";
    foreach ($titles as $i => $title) {
        $text .= ($headings ? $title : $paragraph(3))."\n".$paragraph(mt_rand(80, 900))."\n\n\n\n";
        if ($i === 3) {
            $text .= "\t\tTabla 1:   datos\t \n";
        }
    }

    return $text.'García, J. (2020). Otro artículo. Revista, 1(2), 3-4.';
}

describe('PdfSectionExtractor (caracterización contra el legado)', function () {
    it('produce exactamente el mismo contexto que construirContextoImportante()', function (int $seed, bool $headings, string $lang, string $abstract) {
        $raw = syntheticArticle($seed, $headings, $lang);
        $legacyConfig = ['pdf_context_chars' => 22000, 'pdf_section_chars' => 3500];

        $legacy = construirContextoImportante(normalizarTextoPdf($raw), $abstract, $legacyConfig);
        $new = app(PdfSectionExtractor::class)->buildContext(Text::normalize($raw), $abstract);

        expect($new)->toBe($legacy)
            ->and(PaperId::legacy('T', $new))->toBe('pdf_upload_sections_v1_'.md5('T|'.$legacy));
    })->with([
        'es con encabezados' => [1, true, 'es', ''],
        'en con encabezados' => [2, true, 'en', ''],
        'sin encabezados' => [3, false, 'es', ''],
        'con abstract de búsqueda' => [4, true, 'en', 'Este es el abstract recuperado. Tiene acentos: niño, acción.'],
        'texto corto' => [5, false, 'es', ''],
        'artículo largo' => [6, true, 'es', str_repeat('Abstract largo. ', 300)],
        'otra semilla' => [7, true, 'en', ''],
    ]);

    it('elimina la bibliografía del final', function () {
        $context = app(PdfSectionExtractor::class)->buildContext(syntheticArticle(1));

        expect($context)->not->toContain('García, J. (2020)')
            ->and($context)->toContain('### Metodología')
            ->and(mb_strlen($context))->toBeLessThanOrEqual(22000);
    });
});

describe('PdfTextExtractor', function () {
    function makePdf(string $body): string
    {
        $dompdf = new Dompdf;
        $dompdf->loadHtml('<html><body><h1>Introducción</h1><p>'.htmlspecialchars($body).'</p></body></html>', 'UTF-8');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    $text = 'La investigación educativa analiza el aprendizaje de los niños en la escuela primaria con métodos mixtos.';

    it('extrae texto con pdftotext', function () use ($text) {
        expect(app(PdfTextExtractor::class)->extractFromBinary(makePdf($text)))
            ->toContain('Introducción')->toContain('niños');
    })->skip(fn () => trim((string) shell_exec('command -v pdftotext')) === '', 'pdftotext no instalado');

    it('usa PDFParser como respaldo si pdftotext no está disponible', function () use ($text) {
        config(['codice.pdf.pdftotext_binary' => '/no/existe/pdftotext']);

        expect(app(PdfTextExtractor::class)->extractFromBinary(makePdf($text)))->toContain('investigación');
    });

    it('no usa PDFParser con PDFs grandes', function () use ($text) {
        config(['codice.pdf.pdftotext_binary' => '/no/existe/pdftotext', 'codice.pdf.pdfparser_max_bytes' => 10]);

        expect(fn () => app(PdfTextExtractor::class)->extractFromBinary(makePdf($text)))
            ->toThrow(PdfException::class);
    });

    it('falla con 422 si el archivo no es un PDF', function () {
        try {
            app(PdfTextExtractor::class)->extractFromBinary('esto no es un pdf');
            $this->fail('Debía fallar');
        } catch (PdfException $e) {
            expect($e->status)->toBe(422);
        }
    });
});
