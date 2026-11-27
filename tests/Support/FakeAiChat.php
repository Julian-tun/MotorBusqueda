<?php

namespace Tests\Support;

use App\Exceptions\AiException;
use App\Services\Ai\AiChat;

/**
 * Doble de AiChat: devuelve respuestas programadas y registra las llamadas.
 */
final class FakeAiChat implements AiChat
{
    /** @var list<array{messages: list<array{role: string, content: string}>, temperature: float}> */
    public array $calls = [];

    /** @var list<string|AiException> */
    private array $replies;

    public function __construct(string|AiException ...$replies)
    {
        $this->replies = $replies === [] ? ['Respuesta de IA'] : array_values($replies);
    }

    public function complete(array $messages, float $temperature = 0.25, ?string $model = null): string
    {
        $this->calls[] = ['messages' => $messages, 'temperature' => $temperature];
        $reply = count($this->replies) > 1 ? array_shift($this->replies) : $this->replies[0];

        if ($reply instanceof AiException) {
            throw $reply;
        }

        return $reply;
    }

    public function lastPrompt(): string
    {
        $last = end($this->calls);

        return $last === false ? '' : $last['messages'][1]['content'];
    }
}
