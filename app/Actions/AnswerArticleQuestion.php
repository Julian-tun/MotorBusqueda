<?php

namespace App\Actions;

use App\Exceptions\NotFoundException;
use App\Repositories\Contracts\ArticleTextRepository;
use App\Repositories\Contracts\SummaryRepository;
use App\Services\Ai\AiChat;
use App\Services\Ai\Prompts;
use App\Support\Text;

/**
 * F15 — Chatbot por artículo (port de chatbot_responder.php).
 *
 * Elige fragmentos del texto completo según el tipo de pregunta (palabras clave) y pide a
 * la IA una explicación más profunda que el resumen.
 */
final class AnswerArticleQuestion
{
    /** Frases predefinidas de la interfaz (chatbot_articulo.php). */
    public const PROMPTS = [
        'metodologia' => 'Detállame la metodología del artículo',
        'resultados' => 'Explícame con más profundidad los resultados o hallazgos',
        'conclusion' => 'Profundiza en la conclusión del estudio',
        'objetivo' => 'Dime y explícame el objetivo principal del artículo',
        'limitaciones' => 'Identifica y explica las limitaciones del estudio',
        'aportes' => 'Resalta los aportes importantes del artículo',
        'simple' => 'Explícame este artículo de forma sencilla',
        'palabras_clave' => 'Dame palabras clave importantes y explica por qué son relevantes',
    ];

    private const KEYWORDS = [
        'metodologia' => ['metodología', 'método', 'methods', 'methodology', 'materiales', 'procedimiento', 'muestra', 'instrumento', 'enfoque', 'análisis', 'participantes', 'datos'],
        'resultados' => ['resultados', 'results', 'hallazgos', 'findings', 'efecto', 'impacto', 'mejora', 'evidencia', 'datos', 'tabla', 'figura'],
        'conclusion' => ['conclusión', 'conclusiones', 'conclusion', 'conclusions', 'discusión', 'discussion', 'finalmente', 'se concluye'],
        'objetivo' => ['objetivo', 'objetivos', 'aim', 'objective', 'propósito', 'purpose', 'busca', 'analizar', 'determinar'],
        'limitaciones' => ['limitación', 'limitaciones', 'limitations', 'limitantes', 'restricción', 'futuras investigaciones', 'future work'],
        'aportes' => ['aporte', 'aportes', 'contribución', 'contribuciones', 'contribution', 'implicaciones', 'importancia', 'relevancia'],
        'simple' => ['resumen', 'abstract', 'introducción', 'conclusión', 'resultados'],
        'palabras_clave' => ['palabras clave', 'keywords', 'términos', 'conceptos', 'resumen', 'abstract', 'introducción'],
    ];

    private const DEFAULT_KEYWORDS = ['resumen', 'abstract', 'introducción', 'metodología', 'resultados', 'conclusión'];

    public function __construct(
        private readonly SummaryRepository $summaries,
        private readonly ArticleTextRepository $texts,
        private readonly AiChat $ai,
    ) {}

    /**
     * @return array{answer: string, usesFullText: bool}
     */
    public function __invoke(string $paperId, string $type = 'general', string $question = ''): array
    {
        $summary = $this->summaries->find($paperId);

        if ($summary === null || ! $summary->hasSummary()) {
            throw new NotFoundException('No se encontró el resumen del artículo.');
        }

        $type = array_key_exists($type, self::KEYWORDS) ? $type : 'general';
        $question = trim($question) !== '' ? Text::truncate($question, 500) : (self::PROMPTS[$type] ?? 'Explícame el artículo con más detalle');

        $text = $this->texts->find($paperId);
        $base = $text !== null && trim($text->bestText()) !== '' ? $text->bestText() : $summary->summary;

        $fragments = self::fragments($base, $type, (int) config('codice.ai.chat_fragment_chars', 16000));
        if (trim($fragments) === '') {
            $fragments = Text::truncate(self::normalize($summary->summary), 8000);
        }

        $answer = $this->ai->complete(
            Prompts::articleChat($summary->displayTitle(), $question, $type, $summary->summary, $fragments),
            0.2,
        );

        return ['answer' => trim($answer), 'usesFullText' => $text !== null];
    }

    /**
     * Port exacto de extraerFragmentos(): ventanas de 3 600 caracteres alrededor de cada
     * palabra clave (máx. 8), deduplicadas; si no hay coincidencias, inicio/medio/final.
     */
    public static function fragments(string $text, string $type, int $maxTotal = 16000): string
    {
        $text = self::normalize($text);
        if ($text === '') {
            return '';
        }

        $lower = mb_strtolower($text, 'UTF-8');
        $chunks = [];

        foreach (self::KEYWORDS[$type] ?? self::DEFAULT_KEYWORDS as $keyword) {
            $keyword = mb_strtolower($keyword, 'UTF-8');
            $offset = 0;

            while (count($chunks) < 8 && ($pos = mb_strpos($lower, $keyword, $offset, 'UTF-8')) !== false) {
                $chunks[] = mb_substr($text, max(0, $pos - 1600), 3600, 'UTF-8');
                $offset = $pos + mb_strlen($keyword, 'UTF-8') + 1200;

                if ($offset >= mb_strlen($lower, 'UTF-8')) {
                    break;
                }
            }
        }

        if ($chunks === []) {
            $len = mb_strlen($text, 'UTF-8');
            $chunks[] = mb_substr($text, 0, 5200, 'UTF-8');
            if ($len > 9000) {
                $chunks[] = mb_substr($text, max(0, (int) (($len - 5200) / 2)), 5200, 'UTF-8');
            }
            if ($len > 14000) {
                $chunks[] = mb_substr($text, max(0, $len - 5200), 5200, 'UTF-8');
            }
        }

        $unique = [];
        foreach ($chunks as $chunk) {
            $chunk = self::normalize($chunk);
            $unique[md5(mb_substr($chunk, 0, 500, 'UTF-8'))] ??= $chunk;
        }

        return Text::truncate(self::normalize(implode("\n\n--- FRAGMENTO ---\n\n", $unique)), $maxTotal);
    }

    private static function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", Text::toValidUtf8($text));
        $text = (string) preg_replace('/[ \t]+/u', ' ', $text);
        $text = (string) preg_replace('/\n{3,}/u', "\n\n", $text);

        return trim($text);
    }
}
