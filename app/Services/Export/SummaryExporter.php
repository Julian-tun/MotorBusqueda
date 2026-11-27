<?php

namespace App\Services\Export;

use App\Data\Summary;
use App\Exceptions\UserInputException;
use App\Support\Text;
use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;

/**
 * F13 — Exporta un resumen a TXT, PDF o Word (port de descargar_formato.php).
 */
final class SummaryExporter
{
    public const FORMATS = ['txt', 'pdf', 'word', 'docx'];

    /**
     * @return array{content: string, mime: string, filename: string}
     */
    public function export(Summary $summary, string $format): array
    {
        $format = strtolower(trim($format));
        $base = Text::fileName($summary->title, 'resumen_'.$summary->paperId);
        $title = $summary->title !== '' ? $summary->title : 'Resumen Códice IA';
        $date = now()->format('Y-m-d H:i');

        return match ($format) {
            'txt' => [
                'content' => $this->txt($title, $summary->summary, $date),
                'mime' => 'text/plain; charset=utf-8',
                'filename' => $base.'.txt',
            ],
            'pdf' => [
                'content' => $this->pdf($title, $summary->summary, $date),
                'mime' => 'application/pdf',
                'filename' => $base.'.pdf',
            ],
            'word', 'docx' => [
                'content' => $this->docx($title, $summary->summary, $date),
                'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'filename' => $base.'.docx',
            ],
            default => throw new UserInputException('Formato no permitido. Usa txt, pdf o word.'),
        };
    }

    public function txt(string $title, string $summary, string $date): string
    {
        return "CÓDICE IA - RESUMEN ACADÉMICO\n\n"
            ."Título: {$title}\n"
            ."Fecha de descarga: {$date}\n\n"
            .$summary."\n";
    }

    private function pdf(string $title, string $summary, string $date): string
    {
        $e = fn (string $v) => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $html = '<!doctype html><html><head><meta charset="utf-8"><style>'
            .'body{font-family:DejaVu Sans,Arial,sans-serif;color:#142033;line-height:1.55;margin:36px;}'
            .'.badge{color:#2563eb;font-weight:bold;text-transform:uppercase;font-size:12px;letter-spacing:.08em;}'
            .'h1{font-size:24px;margin:8px 0 12px;}'
            .'.meta{font-size:12px;color:#64748b;margin-bottom:24px;border-bottom:1px solid #dbe5f1;padding-bottom:12px;}'
            .'pre{white-space:pre-wrap;font-family:DejaVu Sans,Arial,sans-serif;font-size:12px;line-height:1.6;}'
            .'</style></head><body>'
            .'<div class="badge">Códice IA</div>'
            .'<h1>'.$e($title).'</h1>'
            .'<div class="meta">Resumen académico generado con IA · '.$e($date).'</div>'
            .'<pre>'.$e($summary).'</pre>'
            .'</body></html>';

        // S8: sin recursos remotos ni PHP embebido.
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setChroot(storage_path('app'));
        $options->setTempDir(sys_get_temp_dir());

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    private function docx(string $title, string $summary, string $date): string
    {
        $word = new PhpWord;
        $word->setDefaultFontName('Arial');
        $word->setDefaultFontSize(11);

        $section = $word->addSection();
        $section->addText('Códice IA - Resumen académico', ['bold' => true, 'color' => '2563EB', 'size' => 12]);
        $section->addText(self::xml($title), ['bold' => true, 'size' => 18]);
        $section->addText('Fecha de descarga: '.$date, ['color' => '64748B', 'size' => 9]);
        $section->addTextBreak();

        foreach (preg_split('/\R/u', $summary) ?: [] as $line) {
            $line = trim($line);
            $line === '' ? $section->addTextBreak() : $section->addText(self::xml($line));
        }

        $path = tempnam(sys_get_temp_dir(), 'codice_docx_');

        try {
            IOFactory::createWriter($word, 'Word2007')->save((string) $path);

            return (string) file_get_contents((string) $path);
        } finally {
            @unlink((string) $path);
        }
    }

    /**
     * PHPWord escribe el texto tal cual en el XML: hay que escapar &, < y >.
     */
    private static function xml(string $value): string
    {
        return htmlspecialchars(Text::clean($value), ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
    }
}
