<?php

namespace App\Actions;

use App\Services\Ai\AiChat;
use App\Services\Ai\Prompts;
use App\Support\Text;
use InvalidArgumentException;

/**
 * F4 — Resumen IA del abstract en 4 apartados (port de proxy.php).
 */
final class SummarizeAbstract
{
    public function __construct(private readonly AiChat $ai) {}

    public function __invoke(string $abstract): string
    {
        $abstract = Text::truncate(Text::clean($abstract), (int) config('codice.ai.max_abstract_chars', 5000));

        if ($abstract === '') {
            throw new InvalidArgumentException('No llegó el abstract para resumir.');
        }

        return $this->ai->complete(Prompts::abstractSummary($abstract));
    }
}
