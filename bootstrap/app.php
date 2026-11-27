<?php

use App\Exceptions\ExternalServiceException;
use App\Exceptions\NotFoundException;
use App\Exceptions\StorageUnavailableException;
use App\Exceptions\UnsafeUrlException;
use App\Exceptions\UserInputException;
use App\Http\Middleware\ContentSecurityPolicy;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/*
| Contrato de errores de la API (el mismo que esperaba el frontend legado):
|   { "error": "mensaje legible en español", "details": "detalle técnico opcional" }
*/
$jsonError = function (string $message, int $status, ?string $details = null) {
    return response()->json(array_filter(
        ['error' => $message, 'details' => $details],
        fn ($v) => $v !== null && $v !== '',
    ), $status);
};

$wantsJson = fn (Request $request) => $request->is('api/*') || $request->expectsJson();

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Render termina TLS en su proxy: confiar en X-Forwarded-* para IP real y https.
        $middleware->trustProxies(at: '*');

        $middleware->append(ContentSecurityPolicy::class);
    })
    ->withExceptions(function (Exceptions $exceptions) use ($jsonError, $wantsJson): void {
        $exceptions->shouldRenderJsonWhen($wantsJson);

        // Errores esperados: ya se registran donde ocurren o no son fallos del sistema.
        $exceptions->dontReport([UserInputException::class, NotFoundException::class, UnsafeUrlException::class]);

        $exceptions->render(function (ExternalServiceException $e, Request $request) use ($jsonError, $wantsJson) {
            if ($wantsJson($request)) {
                $status = $e->status >= 400 && $e->status <= 599 ? $e->status : 502;

                return $jsonError($e->getMessage(), $status, $e->details);
            }
        });

        $exceptions->render(function (StorageUnavailableException $e, Request $request) use ($jsonError, $wantsJson) {
            if ($wantsJson($request)) {
                return $jsonError('La base de datos no está disponible en este momento. Intenta de nuevo en unos minutos.', 503);
            }
        });

        $exceptions->render(function (NotFoundException $e, Request $request) use ($jsonError, $wantsJson) {
            if ($wantsJson($request)) {
                return $jsonError($e->getMessage(), 404);
            }
            abort(404, $e->getMessage());
        });

        $exceptions->render(function (UserInputException|UnsafeUrlException $e, Request $request) use ($jsonError, $wantsJson) {
            if ($wantsJson($request)) {
                return $jsonError($e->getMessage(), 422);
            }
            abort(422, $e->getMessage());
        });

        $exceptions->render(function (ValidationException $e, Request $request) use ($wantsJson) {
            if ($wantsJson($request)) {
                return response()->json(['error' => $e->validator->errors()->first(), 'errors' => $e->errors()], 422);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($jsonError, $wantsJson) {
            if ($wantsJson($request)) {
                $retry = (int) ($e->getHeaders()['Retry-After'] ?? 60);

                return $jsonError("Demasiadas solicitudes. Espera {$retry} segundos e inténtalo de nuevo.", 429)
                    ->withHeaders($e->getHeaders());
            }
        });

        $exceptions->render(function (TokenMismatchException $e, Request $request) use ($jsonError, $wantsJson) {
            if ($wantsJson($request)) {
                return $jsonError('La sesión expiró. Recarga la página e inténtalo de nuevo.', 419);
            }
        });

        // Cualquier otro error HTTP o inesperado en la API: JSON sin filtrar detalles internos.
        $exceptions->render(function (Throwable $e, Request $request) use ($jsonError, $wantsJson) {
            if (! $wantsJson($request) || config('app.debug')) {
                return null;
            }

            if ($e instanceof HttpExceptionInterface) {
                $status = $e->getStatusCode();
                $message = $e->getMessage() !== '' ? $e->getMessage() : match ($status) {
                    404 => 'Recurso no encontrado.',
                    405 => 'Método no permitido.',
                    413 => 'El archivo es demasiado grande.',
                    default => 'No se pudo completar la solicitud.',
                };

                return $jsonError($message, $status)->withHeaders($e->getHeaders());
            }

            return $jsonError('Ocurrió un error inesperado en el servidor.', 500);
        });
    })->create();
