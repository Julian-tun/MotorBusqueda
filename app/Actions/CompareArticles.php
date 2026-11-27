<?php

namespace App\Actions;

use App\Data\Summary;
use App\Exceptions\UserInputException;
use App\Repositories\Contracts\SummaryRepository;
use App\Services\Ai\AiChat;
use App\Services\Ai\Prompts;

/**
 * F16 — Comparador de artículos (port de comparar_responder.php).
 */
final class CompareArticles
{
    public const MAX_ARTICLES = 10;

    public function __construct(
        private readonly SummaryRepository $summaries,
        private readonly AiChat $ai,
    ) {}

    /**
     * @param  list<string>  $paperIds
     */
    public function __invoke(array $paperIds): string
    {
        $docs = array_values(array_filter(
            $this->summaries->findMany(array_slice($paperIds, 0, self::MAX_ARTICLES)),
            fn (Summary $s) => $s->hasSummary(),
        ));

        if (count($docs) < 2) {
            throw new UserInputException('Selecciona al menos 2 artículos con resumen para comparar.');
        }

        $articles = array_map(fn (Summary $s) => ['title' => $s->displayTitle(), 'summary' => $s->summary], $docs);

        return trim($this->ai->complete(Prompts::comparison($articles), 0.2));
    }
}
