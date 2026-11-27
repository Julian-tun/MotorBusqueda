<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Content-Security-Policy estricta para las páginas HTML.
 *
 * El frontend no usa scripts ni estilos inline ni eval (módulos de Vite), así que basta con
 * 'self'. Las demás cabeceras de seguridad las pone Apache (docker/apache/security.conf).
 * Durante `npm run dev` (Vite en caliente) no se aplica, para permitir el servidor de HMR.
 */
class ContentSecurityPolicy
{
    private const POLICY = [
        "default-src 'self'",
        "script-src 'self'",
        "style-src 'self'",
        "img-src 'self' data:",
        "font-src 'self'",
        "connect-src 'self'",
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
        "frame-ancestors 'self'",
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $isHtml = str_contains((string) $response->headers->get('Content-Type'), 'text/html');

        if ($isHtml && ! Vite::isRunningHot() && ! $response->headers->has('Content-Security-Policy')) {
            $policy = self::POLICY;

            if ($request->isSecure()) {
                $policy[] = 'upgrade-insecure-requests';
            }

            $response->headers->set('Content-Security-Policy', implode('; ', $policy));
        }

        return $response;
    }
}
