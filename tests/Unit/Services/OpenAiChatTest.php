<?php

use App\Exceptions\AiException;
use App\Services\Ai\AiChat;
use App\Services\Ai\Prompts;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    config(['codice.openai.api_key' => 'sk-test', 'codice.openai.retries' => 2]);
});

function openAiReply(string $content): array
{
    return ['choices' => [['message' => ['role' => 'assistant', 'content' => $content]]]];
}

it('envía el modelo, la temperatura y los mensajes y devuelve el contenido', function () {
    Http::fake(['api.openai.com/*' => Http::response(openAiReply("  Hola  \n"))]);

    $answer = app(AiChat::class)->complete(Prompts::abstractSummary('abc'), 0.2);

    expect($answer)->toBe('Hola');
    Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer sk-test')
        && $r['model'] === 'gpt-4o-mini'
        && $r['temperature'] === 0.2
        && $r['messages'][0]['role'] === 'system'
        && str_ends_with($r['messages'][1]['content'], "Abstract:\nabc"));
});

it('reintenta ante 429 y 5xx', function () {
    Sleep::fake();
    Http::fakeSequence('api.openai.com/*')
        ->push([], 500)
        ->push([], 429)
        ->push(openAiReply('ok'));

    expect(app(AiChat::class)->complete([['role' => 'user', 'content' => 'x']]))->toBe('ok');
    Http::assertSentCount(3);
});

it('no reintenta errores del cliente y expone el detalle', function () {
    Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'Invalid API key']], 401)]);

    try {
        app(AiChat::class)->complete([['role' => 'user', 'content' => 'x']]);
        $this->fail('Debía lanzar excepción');
    } catch (AiException $e) {
        expect($e->status)->toBe(401)
            ->and($e->getMessage())->toBe('La IA respondió con HTTP 401')
            ->and($e->details)->toBe('Invalid API key');
    }

    Http::assertSentCount(1);
});

it('falla con mensaje claro si falta la API key o no hay contenido', function () {
    Http::fake(['api.openai.com/*' => Http::response(openAiReply('   '))]);

    expect(fn () => app(AiChat::class)->complete([['role' => 'user', 'content' => 'x']]))
        ->toThrow(AiException::class, 'La IA no devolvió contenido.');

    config(['codice.openai.api_key' => '']);
    expect(fn () => app(AiChat::class)->complete([['role' => 'user', 'content' => 'x']]))
        ->toThrow(AiException::class, 'OPENAI_API_KEY');
});

it('conserva los prompts del legado', function () {
    $full = Prompts::fullSummary('T', 'CTX')[1]['content'];
    $chat = Prompts::articleChat('T', 'P', 'metodologia', 'R', 'F')[1]['content'];
    $cmp = Prompts::comparison([['title' => 'A', 'summary' => 'ra'], ['title' => 'B', 'summary' => 'rb']])[1]['content'];

    expect($full)->toContain('9. Palabras clave sugeridas')->toEndWith("Contenido seleccionado del PDF:\nCTX")
        ->and($chat)->toContain('Tipo de análisis solicitado: metodologia')
        ->and($cmp)->toContain("ARTÍCULO 1\nTítulo: A\nResumen:\nra\n\n=========================\n\nARTÍCULO 2");
});
