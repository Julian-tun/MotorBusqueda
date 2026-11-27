<?php

namespace App\Services\Pdf;

use App\Exceptions\PdfException;
use Illuminate\Support\Facades\Log;
use Smalot\PdfParser\Parser;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Extrae el texto de un PDF. Port de extraerTextoPdfSeguro():
 *   1) `pdftotext -layout -enc UTF-8` (Poppler, poca memoria) mediante Symfony Process
 *      (sin shell_exec ni interpolación de comandos);
 *   2) respaldo con smalot/pdfparser solo para PDFs pequeños (≤ 6 MB) para no agotar
 *      la memoria del contenedor en Render.
 */
final class PdfTextExtractor
{
    /**
     * @throws PdfException
     */
    public function extractFromBinary(string $binary): string
    {
        $path = tempnam(sys_get_temp_dir(), 'codice_pdf_');

        if ($path === false) {
            throw new PdfException('No se pudo crear un archivo temporal para el PDF.', 500);
        }

        try {
            file_put_contents($path, $binary);

            return $this->extractFromFile($path);
        } finally {
            @unlink($path);
        }
    }

    /**
     * @throws PdfException
     */
    public function extractFromFile(string $path): string
    {
        if (! is_file($path)) {
            throw PdfException::unreadable('El archivo PDF no existe.');
        }

        $text = $this->withPdftotext($path);
        if ($text !== null) {
            return $text;
        }

        $size = (int) (filesize($path) ?: 0);
        if ($size > (int) config('codice.pdf.pdfparser_max_bytes')) {
            throw PdfException::unreadable(
                'No se pudo extraer texto del PDF.',
                'No se pudo extraer texto con pdftotext y el PDF es demasiado pesado para usar PDFParser sin agotar memoria.',
            );
        }

        try {
            $text = trim((new Parser)->parseFile($path)->getText());
        } catch (Throwable $e) {
            throw PdfException::unreadable('No se pudo extraer texto del PDF.', $e->getMessage());
        }

        if ($text === '') {
            throw PdfException::unreadable('El PDF no contiene texto legible.');
        }

        return $text;
    }

    private function withPdftotext(string $path): ?string
    {
        $process = new Process([
            (string) config('codice.pdf.pdftotext_binary', 'pdftotext'),
            '-layout', '-enc', 'UTF-8', $path, '-',
        ]);
        $process->setTimeout(90);

        try {
            $process->run();
        } catch (Throwable $e) {
            Log::info('pdftotext no disponible; se usa PDFParser.', ['error' => $e->getMessage()]);

            return null;
        }

        if (! $process->isSuccessful()) {
            Log::info('pdftotext falló; se usa PDFParser.', ['error' => trim($process->getErrorOutput())]);

            return null;
        }

        $text = trim($process->getOutput());

        // Igual que el legado: menos de 80 caracteres se considera "sin texto" (PDF escaneado, etc.).
        return mb_strlen($text, 'UTF-8') > 80 ? $text : null;
    }
}
