<?php

namespace App\Services\Ai;

use App\Exceptions\AiException;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Log;

/**
 * Traduce al inglés las búsquedas escritas en español: la mayoría de la literatura científica
 * está indexada en inglés. Si la IA falla, se busca con la consulta original (nunca bloquea).
 */
final class QueryTranslator
{
    private const SPANISH_WORDS = [
        'de', 'la', 'el', 'los', 'las', 'del', 'en', 'y', 'para', 'con', 'sobre', 'por', 'un', 'una',
        'educación', 'salud', 'enfermedad', 'estudiantes', 'aprendizaje', 'efecto', 'efectos', 'análisis',
    ];

    public function __construct(private readonly AiChat $ai, private readonly Cache $cache) {}

    /**
     * @return string|null la consulta en inglés, o null si no hace falta o no se pudo traducir
     */
    public function toEnglish(string $query): ?string
    {
        $query = trim($query);

        if ($query === '' || ! self::looksSpanish($query) || trim((string) config('codice.openai.api_key')) === '') {
            return null;
        }

        $key = 'translate:en:v1:'.md5(mb_strtolower($query, 'UTF-8'));
        $cached = $this->cache->get($key);

        if (is_string($cached)) {
            return $cached !== '' ? $cached : null;
        }

        try {
            $answer = $this->ai->complete([
                ['role' => 'system', 'content' => 'You translate academic search queries from Spanish to English. Reply with the English search query only: no quotes, no explanations. Keep technical terms, acronyms and proper names.'],
                ['role' => 'user', 'content' => $query],
            ], 0.0);
        } catch (AiException $e) {
            Log::info('No se pudo traducir la búsqueda; se usa la original.', ['error' => $e->getMessage()]);

            return null;
        }

        $english = trim(strtok(trim($answer, " \t\n\r\"'«»“”"), "\n") ?: '');
        $useful = $english !== '' && mb_strlen($english) <= 300 && mb_strtolower($english) !== mb_strtolower($query);

        $this->cache->put($key, $useful ? $english : '', now()->addDays(30));

        return $useful ? $english : null;
    }

    public static function looksSpanish(string $query): bool
    {
        if (preg_match('/[áéíóúñü¿¡]/iu', $query) === 1) {
            return true;
        }

        $words = preg_split('/[^\p{L}]+/u', mb_strtolower($query, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_intersect($words, self::SPANISH_WORDS) !== [];
    }
}
