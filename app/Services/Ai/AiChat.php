<?php

namespace App\Services\Ai;

use App\Exceptions\AiException;

interface AiChat
{
    /**
     * Envía una conversación al modelo y devuelve el texto de la respuesta.
     *
     * @param  list<array{role: string, content: string}>  $messages
     *
     * @throws AiException
     */
    public function complete(array $messages, float $temperature = 0.25, ?string $model = null): string;
}
