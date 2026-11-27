<?php

namespace App\Http\Controllers\Api;

use App\Actions\AnswerArticleQuestion;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChatRequest;
use App\Support\AcademicText;
use Illuminate\Http\JsonResponse;

/**
 * F15 — POST /api/articles/{paperId}/chat (antes chatbot_responder.php).
 */
class ChatController extends Controller
{
    public function __invoke(ChatRequest $request, string $paperId, AnswerArticleQuestion $answer): JsonResponse
    {
        $result = $answer($paperId, (string) $request->input('tipo', 'general'), (string) $request->input('pregunta', ''));

        return response()->json([
            'respuesta' => $result['answer'],
            'respuestaHtml' => AcademicText::toHtml($result['answer']),
            'usaTextoCompleto' => $result['usesFullText'],
        ]);
    }
}
