<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protege las operaciones destructivas (hallazgo S3).
 *
 * - Si ADMIN_TOKEN está definido, exige la cabecera `X-Admin-Token` con ese valor.
 * - Si no está definido, permite la operación (comportamiento actual del legado) y deja un
 *   aviso en los logs para que el propietario lo configure.
 */
class EnsureAdminToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('codice.security.admin_token');

        if ($expected === '') {
            Log::warning('ADMIN_TOKEN no definido: la eliminación de resúmenes no está protegida.', ['ip' => $request->ip()]);

            return $next($request);
        }

        $given = (string) $request->header('X-Admin-Token', '');

        if ($given === '' || ! hash_equals($expected, $given)) {
            return response()->json(['error' => 'Token de administración no válido.'], 403);
        }

        return $next($request);
    }
}
