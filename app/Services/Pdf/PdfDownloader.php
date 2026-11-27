<?php

namespace App\Services\Pdf;

use App\Exceptions\PdfException;
use App\Exceptions\UnsafeUrlException;
use App\Services\Search\OpenAlexClient;
use App\Support\UrlGuard;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Response;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * Descarga el PDF de un artículo. Port de descargarPdfAutomatico() / buscarPdfEnHtml() /
 * construirCandidatosPdf() de procesar_articulo.php, con dos mejoras de seguridad:
 *   - cada URL (incluidas las redirecciones, seguidas a mano) pasa por UrlGuard (SSRF);
 *   - límite de tamaño de descarga (40 MB por defecto).
 */
final class PdfDownloader
{
    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124 Safari/537.36';

    private const MAX_REDIRECTS = 8;

    public function __construct(
        private readonly Http $http,
        private readonly UrlGuard $guard,
    ) {}

    /**
     * Prueba los candidatos en orden (pdfUrl, articleUrl, https://doi.org/<doi>).
     *
     * @return array{binary: string, url: string}
     *
     * @throws PdfException
     */
    public function download(string $pdfUrl = '', string $articleUrl = '', string $doi = ''): array
    {
        $candidates = self::candidates($pdfUrl, $articleUrl, $doi);

        if ($candidates === []) {
            throw new PdfException('Este resultado no tiene PDF directo ni página del artículo para buscar el PDF.', 400);
        }

        $errors = [];

        foreach ($candidates as $candidate) {
            try {
                return $this->downloadFrom($candidate);
            } catch (PdfException $e) {
                $errors[] = $candidate.' => '.($e->details ?? $e->getMessage());
            }
        }

        throw new PdfException(
            'No se pudo encontrar o descargar un PDF válido del artículo.',
            502,
            implode(' | ', $errors),
        );
    }

    /**
     * Descarga una URL; si devuelve HTML busca dentro el enlace real al PDF (hasta N saltos).
     *
     * @return array{binary: string, url: string}
     */
    public function downloadFrom(string $url): array
    {
        $current = $url;
        $visited = [];
        $lastError = '';
        $hops = (int) config('codice.pdf.max_html_hops', 4);

        for ($i = 0; $i < $hops; $i++) {
            if ($current === '' || isset($visited[$current])) {
                break;
            }
            $visited[$current] = true;

            try {
                [$response, $effectiveUrl] = $this->fetch($current);
            } catch (UnsafeUrlException $e) {
                $lastError = $e->getMessage();
                break;
            } catch (ConnectionException|RuntimeException $e) {
                $lastError = $e->getMessage();

                continue;
            }

            $body = $response->body();

            if (! $response->successful() || $body === '') {
                $lastError = 'HTTP '.$response->status();

                continue;
            }

            $body = self::stripBeforePdfHeader($body);
            if (self::looksLikePdf($body)) {
                return ['binary' => $body, 'url' => $effectiveUrl];
            }

            $contentType = (string) $response->header('Content-Type');
            if (stripos($contentType, 'html') !== false || preg_match('/<html|<!doctype html/i', substr($body, 0, 5000)) === 1) {
                $found = self::findPdfInHtml($body, $effectiveUrl);
                if ($found !== '') {
                    $current = $found;
                    $lastError = 'La URL inicial no era PDF; se encontró un enlace alternativo.';

                    continue;
                }
            }

            $lastError = 'La URL descargada no parece ser un PDF válido. Content-Type: '.$contentType;
        }

        throw new PdfException('No se pudo descargar un PDF válido.', 502, $lastError ?: 'No se pudo descargar un PDF válido.');
    }

    /**
     * GET con redirecciones seguidas manualmente para validar cada salto.
     *
     * @return array{0: Response, 1: string}
     */
    private function fetch(string $url): array
    {
        $config = config('codice.pdf');
        $maxBytes = (int) $config['max_download_bytes'];

        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; $redirects++) {
            $target = $this->guard->inspect($url);

            $response = $this->http
                ->withUserAgent(self::USER_AGENT)
                ->withHeaders([
                    'Accept' => 'application/pdf,text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                    'Accept-Language' => 'es-MX,es;q=0.9,en;q=0.8',
                    'Referer' => 'https://www.semanticscholar.org/',
                ])
                ->withoutRedirecting()
                ->connectTimeout((int) $config['connect_timeout'])
                ->timeout((int) $config['download_timeout'])
                ->withOptions([
                    'decode_content' => true,
                    // Fija la IP ya validada: el cliente no vuelve a resolver el DNS (anti DNS rebinding).
                    'curl' => [CURLOPT_RESOLVE => ["{$target['host']}:{$target['port']}:{$target['ip']}"]],
                    'on_headers' => function (ResponseInterface $r) use ($maxBytes) {
                        if ((int) $r->getHeaderLine('Content-Length') > $maxBytes) {
                            throw new RuntimeException('El archivo supera el tamaño máximo permitido.');
                        }
                    },
                    'progress' => function ($total, $downloaded) use ($maxBytes) {
                        if ($downloaded > $maxBytes) {
                            throw new RuntimeException('El archivo supera el tamaño máximo permitido.');
                        }
                    },
                ])
                ->get($url);

            if (strlen($response->body()) > $maxBytes) {
                throw new RuntimeException('El archivo supera el tamaño máximo permitido.');
            }

            if ($response->redirect() && $response->header('Location') !== '') {
                $url = self::resolveRelative($url, $response->header('Location'));

                continue;
            }

            return [$response, $url];
        }

        throw new RuntimeException('Demasiadas redirecciones.');
    }

    /**
     * @return list<string>
     */
    public static function candidates(string $pdfUrl, string $articleUrl, string $doi): array
    {
        $candidates = array_filter([trim($pdfUrl), trim($articleUrl)]);

        $doi = OpenAlexClient::stripDoi($doi);
        if ($doi !== '') {
            $candidates[] = 'https://doi.org/'.ltrim($doi, '/');
        }

        return array_values(array_unique($candidates));
    }

    public static function findPdfInHtml(string $html, string $baseUrl): string
    {
        $patterns = [
            // Metadatos académicos comunes
            '/<meta[^>]+name=["\']citation_pdf_url["\'][^>]+content=["\']([^"\']+)["\']/i',
            '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+name=["\']citation_pdf_url["\']/i',
            // Enlaces directos a PDF
            '/href=["\']([^"\']+\.pdf(?:\?[^"\']*)?)["\']/i',
            '/src=["\']([^"\']+\.pdf(?:\?[^"\']*)?)["\']/i',
            // Botones/enlaces tipo OJS: <a href=".../article/view/401/785">PDF</a>
            '/<a[^>]+href=["\']([^"\']+)["\'][^>]*>\s*(?:<[^>]+>\s*)*(?:PDF|Descargar PDF|Download PDF|Texto completo|Full Text)\s*(?:<\/[^>]+>\s*)*<\/a>/iu',
            // Enlaces hacia la página editorial
            '/<a[^>]+href=["\']([^"\']+)["\'][^>]*>\s*(?:<[^>]+>\s*)*(?:View via Publisher|Publisher|Ver en editorial|Ver artículo|Article)\s*(?:<\/[^>]+>\s*)*<\/a>/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $html, $m) === 1) {
                $candidate = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));

                if ($candidate === '' || stripos($candidate, 'javascript:') === 0 || stripos($candidate, 'mailto:') === 0) {
                    continue;
                }

                return self::resolveRelative($baseUrl, $candidate);
            }
        }

        return '';
    }

    public static function resolveRelative(string $base, string $relative): string
    {
        if (preg_match('/^https?:\/\//i', $relative) === 1) {
            return $relative;
        }

        $parts = parse_url($base);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return $relative;
        }

        $scheme = $parts['scheme'];
        $origin = $scheme.'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        if (str_starts_with($relative, '//')) {
            return $scheme.':'.$relative;
        }

        if (str_starts_with($relative, '/')) {
            return $origin.$relative;
        }

        $dir = (string) preg_replace('#/[^/]*$#', '/', $parts['path'] ?? '/');

        return $origin.($dir === '' ? '/' : $dir).$relative;
    }

    public static function stripBeforePdfHeader(string $binary): string
    {
        $pos = strpos($binary, '%PDF');

        return $pos === false ? $binary : substr($binary, $pos);
    }

    public static function looksLikePdf(string $binary): bool
    {
        return str_contains(substr($binary, 0, 2048), '%PDF');
    }
}
