<?php

namespace App\Services\Ai;

use App\Exceptions\AiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;
use Throwable;

/**
 * Cliente de OpenAI Chat Completions. Port de call_openai_chat() (ai_helper.php) con
 * reintentos SOLO para errores transitorios (429 / 5xx / conexión).
 */
final class OpenAiChat implements AiChat
{
    public function __construct(private readonly Http $http) {}

    public function complete(array $messages, float $temperature = 0.25, ?string $model = null): string
    {
        $config = config('codice.openai');
        $apiKey = trim((string) $config['api_key']);

        if ($apiKey === '') {
            throw new AiException('La API Key del servidor no está configurada. Configura OPENAI_API_KEY.', 503);
        }

        $payload = [
            'model' => $model ?: (string) $config['model'],
            'temperature' => $temperature,
            'messages' => $messages,
        ];

        try {
            $response = $this->http
                ->withToken($apiKey)
                ->acceptJson()
                ->asJson()
                ->connectTimeout((int) $config['connect_timeout'])
                ->timeout((int) $config['timeout'])
                ->retry(
                    (int) $config['retries'] + 1,
                    fn (int $attempt) => $attempt * 1000,
                    fn (Throwable $e) => $e instanceof ConnectionException
                        || ($e instanceof RequestException && self::isTransient($e->response)),
                    throw: false,
                )
                ->post((string) $config['url'], $payload);
        } catch (ConnectionException $e) {
            throw new AiException('Error de conexión con IA: '.$e->getMessage(), 502, null, $e);
        }

        if (! $response->successful()) {
            $detail = $response->json('error.message');

            throw new AiException(
                "La IA respondió con HTTP {$response->status()}",
                $response->status() >= 500 ? 502 : $response->status(),
                is_string($detail) ? $detail : Str::limit($response->body(), 300),
            );
        }

        if (! is_array($response->json())) {
            throw new AiException('La respuesta de IA no es JSON válido.', 502);
        }

        $content = trim((string) $response->json('choices.0.message.content', ''));

        if ($content === '') {
            throw new AiException('La IA no devolvió contenido.', 502);
        }

        return $content;
    }

    private static function isTransient(Response $response): bool
    {
        return $response->status() === 429 || $response->serverError();
    }
}
