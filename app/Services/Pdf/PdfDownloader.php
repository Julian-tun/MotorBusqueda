<?php

namespace App\Services\Pdf;

use App\Exceptions\PdfException;
use App\Exceptions\UnsafeUrlException;
use App\Services\Search\OpenAlexClient;
use App\Support\UrlGuard;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Response;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * Descarga el PDF de un artículo. Port de descargarPdfAutomatico() / buscarPdfEnHtml() /
 * construirCandidatosPdf() de procesar_articulo.php, con estas mejoras:
 *   - cada URL (incluidas las redirecciones, seguidas a mano) pasa por UrlGuard (SSRF);
 *   - límite de tamaño de descarga (40 MB por defecto);
 *   - cookies conservadas entre redirecciones (muchas revistas OJS redirigen en bucle sin ellas);
 *   - dos "identidades": navegador y cliente académico honesto. Varias editoriales
 *     (Springer, Nature, AgEcon…) responden con un "Client Challenge" a los navegadores
 *     simulados, pero entregan el PDF a un cliente que se identifica como tal;
 *   - presupuesto de tiempo global para no exceder el límite de la petición.
 */
final class PdfDownloader
{
    public const BROWSER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    public const CLIENT_AGENT = 'CodiceIA/2.1 (academic full-text retrieval)';

    private const MAX_REDIRECTS = 10;

    /** Hosts que exigen JavaScript para entregar el PDF: se resuelven por otra vía (Europe PMC). */
    private const JS_ONLY_HOSTS = ['pmc.ncbi.nlm.nih.gov', 'www.ncbi.nlm.nih.gov', 'europepmc.org'];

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

        return $this->downloadAny($candidates);
    }

    /**
     * Prueba una lista de URLs hasta obtener un PDF válido.
     *
     * @param  list<string>  $urls
     * @param  float|null  $deadline  instante (microtime) a partir del cual no se intenta nada más
     * @return array{binary: string, url: string}
     *
     * @throws PdfException con el detalle de cada intento fallido
     */
    public function downloadAny(array $urls, ?float $deadline = null): array
    {
        $errors = [];

        foreach (array_values(array_unique(array_filter(array_map('trim', $urls)))) as $candidate) {
            if ($deadline !== null && microtime(true) >= $deadline) {
                $errors[] = $candidate.' => omitido: se agotó el tiempo de búsqueda';

                continue;
            }

            if (self::isJsOnly($candidate)) {
                $errors[] = $candidate.' => omitido: el sitio exige JavaScript';

                continue;
            }

            try {
                return $this->downloadFrom($candidate, $deadline);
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
     * Descarga una URL probando primero como navegador y, si el sitio la bloquea o devuelve
     * una página de verificación, como cliente académico.
     *
     * @return array{binary: string, url: string}
     */
    public function downloadFrom(string $url, ?float $deadline = null): array
    {
        $errors = [];
        $attempts = [[self::BROWSER_AGENT, '2.0'], [self::CLIENT_AGENT, '2.0']];

        for ($i = 0; $i < count($attempts); $i++) {
            if ($deadline !== null && microtime(true) >= $deadline) {
                break;
            }

            [$agent, $version] = $attempts[$i];

            try {
                return $this->downloadWithAgent($url, $agent, $deadline, $version);
            } catch (PdfException $e) {
                $error = (string) ($e->details ?? $e->getMessage());
                $errors[] = $error;

                // Errores que no cambian con otra identidad: no se repite la descarga.
                if ($e->status === 400 || $e->status === 413) {
                    break;
                }

                // Servidores con HTTP/2 defectuoso: un último intento con HTTP/1.1.
                if ($version === '2.0' && stripos($error, 'HTTP/2') !== false && count($attempts) === 2) {
                    $attempts[] = [$agent, '1.1'];
                }
            }
        }

        $unique = array_values(array_unique($errors));

        throw new PdfException('No se pudo descargar un PDF válido.', 502, implode(' / ', $unique) ?: 'No se pudo descargar un PDF válido.');
    }

    /**
     * Descarga una URL con una identidad; si devuelve HTML busca dentro el enlace real al PDF
     * (hasta N saltos).
     *
     * @return array{binary: string, url: string}
     */
    private function downloadWithAgent(string $url, string $agent, ?float $deadline, string $httpVersion = '2.0'): array
    {
        $current = $url;
        $visited = [];
        $lastError = '';
        $hops = (int) config('codice.pdf.max_html_hops', 4);
        $cookies = new CookieJar;

        for ($i = 0; $i < $hops; $i++) {
            if ($current === '' || isset($visited[$current])) {
                break;
            }
            $visited[$current] = true;

            try {
                [$response, $effectiveUrl] = $this->fetch($current, $agent, $cookies, $deadline, $httpVersion);
            } catch (UnsafeUrlException $e) {
                throw new PdfException('URL no permitida.', 400, $e->getMessage());
            } catch (ConnectionException|RuntimeException $e) {
                if (str_contains($e->getMessage(), 'tamaño máximo')) {
                    throw new PdfException('El PDF es demasiado grande.', 413, $e->getMessage());
                }
                $lastError = self::shortError($e->getMessage());

                break;
            }

            $body = $response->body();

            if (! $response->successful() || $body === '') {
                $lastError = 'HTTP '.$response->status().(self::isChallenge($body) ? ' (verificación anti-bots)' : '');

                break;
            }

            $body = self::stripBeforePdfHeader($body);
            if (self::looksLikePdf($body)) {
                return ['binary' => $body, 'url' => $effectiveUrl];
            }

            if (self::isChallenge($body)) {
                $lastError = 'El sitio pidió una verificación anti-bots';

                break;
            }

            $contentType = (string) $response->header('Content-Type');
            if (stripos($contentType, 'html') !== false || preg_match('/<html|<!doctype html/i', substr($body, 0, 5000)) === 1) {
                $found = self::findPdfInHtml($body, $effectiveUrl);
                if ($found !== '' && ! isset($visited[$found])) {
                    $current = $found;
                    $lastError = 'La página no enlazaba a un PDF descargable.';

                    continue;
                }

                $lastError = 'La página del artículo no ofrece un PDF de acceso abierto.';

                break;
            }

            $lastError = 'La URL descargada no parece ser un PDF válido. Content-Type: '.$contentType;

            break;
        }

        throw new PdfException('No se pudo descargar un PDF válido.', 502, $lastError ?: 'No se pudo descargar un PDF válido.');
    }

    /**
     * GET con redirecciones seguidas manualmente para validar cada salto.
     *
     * @return array{0: Response, 1: string}
     */
    private function fetch(string $url, string $agent, CookieJar $cookies, ?float $deadline, string $httpVersion): array
    {
        $config = config('codice.pdf');
        $maxBytes = (int) $config['max_download_bytes'];

        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; $redirects++) {
            $target = $this->guard->inspect($url);
            $timeout = (int) $config['download_timeout'];

            if ($deadline !== null) {
                $remaining = (int) floor($deadline - microtime(true));
                if ($remaining < 3) {
                    throw new RuntimeException('Se agotó el tiempo de búsqueda del PDF.');
                }
                $timeout = min($timeout, $remaining);
            }

            $response = $this->http
                ->withUserAgent($agent)
                ->withHeaders([
                    'Accept' => 'application/pdf,text/html;q=0.9,application/xhtml+xml;q=0.9,*/*;q=0.8',
                    'Accept-Language' => 'es-MX,es;q=0.9,en;q=0.8',
                ])
                ->withoutRedirecting()
                ->connectTimeout(min((int) $config['connect_timeout'], $timeout))
                ->timeout($timeout)
                ->withOptions([
                    // HTTP/2 (negociado por ALPN; cae a 1.1 si el servidor no lo soporta). Varios
                    // CDN editoriales tratan HTTP/1.1 como tráfico automatizado sospechoso.
                    'version' => $httpVersion,
                    'decode_content' => true,
                    'cookies' => $cookies,
                    // Fija la IP ya validada: el cliente no vuelve a resolver el DNS (anti DNS rebinding).
                    'curl' => [CURLOPT_RESOLVE => [self::resolveEntry($target)]],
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
     * @param  array{host: string, port: int, ip: string}  $target
     */
    private static function resolveEntry(array $target): string
    {
        $ip = str_contains($target['ip'], ':') ? '['.$target['ip'].']' : $target['ip'];

        return "{$target['host']}:{$target['port']}:{$ip}";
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

    public static function isJsOnly(string $url): bool
    {
        return in_array(strtolower((string) parse_url($url, PHP_URL_HOST)), self::JS_ONLY_HOSTS, true);
    }

    /**
     * Páginas de verificación anti-bots (Cloudflare, AWS WAF, Akamai, PMC…).
     */
    public static function isChallenge(string $body): bool
    {
        $head = substr($body, 0, 6000);

        return preg_match('/<title>\s*(?:Client Challenge|Just a moment|Attention Required|Access Denied|Preparing to download|Verifying)|cf-browser-verification|challenge-platform|awswaf|_Incapsula_Resource/i', $head) === 1;
    }

    public static function findPdfInHtml(string $html, string $baseUrl): string
    {
        $patterns = [
            // Metadatos académicos comunes
            '/<meta[^>]+name=["\']citation_pdf_url["\'][^>]+content=["\']([^"\']+)["\']/i',
            '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+name=["\']citation_pdf_url["\']/i',
            // <link rel="alternate" type="application/pdf" href="…">
            '/<link[^>]+type=["\']application\/pdf["\'][^>]+href=["\']([^"\']+)["\']/i',
            '/<link[^>]+href=["\']([^"\']+)["\'][^>]+type=["\']application\/pdf["\']/i',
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

        return $pos === false || $pos > 1024 ? $binary : substr($binary, $pos);
    }

    public static function looksLikePdf(string $binary): bool
    {
        return str_starts_with($binary, '%PDF');
    }

    private static function shortError(string $message): string
    {
        if (preg_match('/cURL error (\d+): ([^(]+)/', $message, $m) === 1) {
            return trim($m[2]);
        }

        return mb_substr($message, 0, 200);
    }
}
