<?php

use App\Data\Summary;
use App\Services\Export\SummaryExporter;
use App\Support\AcademicText;

$summary = fn () => new Summary('s2:abc', 'Educación & IA <2026>', "1. Ficha rápida\n• Título: X & Y\n\n2. Resumen");

describe('SummaryExporter', function () use ($summary) {
    it('exporta TXT con la cabecera de Códice IA', function () use ($summary) {
        $this->travelTo(now()->setDate(2026, 5, 1)->setTime(10, 30));
        $file = app(SummaryExporter::class)->export($summary(), 'txt');

        expect($file['filename'])->toBe('Educacion_IA_2026.txt')
            ->and($file['mime'])->toBe('text/plain; charset=utf-8')
            ->and($file['content'])->toStartWith("CÓDICE IA - RESUMEN ACADÉMICO\n\nTítulo: Educación & IA <2026>\nFecha de descarga: 2026-05-01 10:30\n\n1. Ficha");
    });

    it('exporta un PDF válido', function () use ($summary) {
        $file = app(SummaryExporter::class)->export($summary(), 'pdf');

        expect($file['content'])->toStartWith('%PDF')->and($file['filename'])->toEndWith('.pdf');
    });

    it('exporta un DOCX válido escapando caracteres XML', function () use ($summary) {
        $file = app(SummaryExporter::class)->export($summary(), 'word');
        $path = tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($path, $file['content']);
        $zip = new ZipArchive;
        $zip->open($path);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($path);

        expect($file['filename'])->toEndWith('.docx')
            ->and($xml)->toContain('Educación &amp; IA &lt;2026&gt;')
            ->and(simplexml_load_string($xml))->not->toBeFalse();
    });

    it('rechaza formatos desconocidos', function () use ($summary) {
        expect(fn () => app(SummaryExporter::class)->export($summary(), 'exe'))->toThrow(InvalidArgumentException::class);
    });
});

describe('AcademicText', function () {
    it('renderiza títulos numerados, viñetas, negritas y tablas', function () {
        $html = AcademicText::toHtml("1. Ficha rápida\n• **Título:** X\n### Sub\nTexto\n\n| A | B |\n|---|---|\n| 1 | **2** |");

        expect($html)->toBe('<div class="academic-content"><h4>Ficha rápida</h4>'
            .'<div class="nice-bullet"><strong>Título:</strong> X</div><h4>Sub</h4><p>Texto</p>'
            .'<div class="table-wrap"><table class="academic-table"><thead><tr><th>A</th><th>B</th></tr></thead>'
            .'<tbody><tr><td>1</td><td><strong>2</strong></td></tr></tbody></table></div></div>');
    });

    it('escapa cualquier HTML del modelo', function () {
        $html = AcademicText::toHtml("<script>alert(1)</script>\n• <img src=x onerror=alert(1)>\n| <b>x</b> | y |\n|---|---|");

        expect($html)->not->toContain('<script')->not->toContain('<img')->not->toContain('<b>')
            ->and($html)->toContain('&lt;script&gt;');
    });

    it('limpia marcas Markdown para texto plano', function () {
        expect(AcademicText::plain("## Título\n**negrita**\n- uno\n* dos\n`code`"))->toBe("Título\nnegrita\n• uno\n• dos\ncode");
    });
});
