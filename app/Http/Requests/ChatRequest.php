<?php

namespace App\Http\Requests;

use App\Actions\AnswerArticleQuestion;
use Illuminate\Validation\Rule;

class ChatRequest extends ApiRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tipo' => ['nullable', 'string', Rule::in([...array_keys(AnswerArticleQuestion::PROMPTS), 'general'])],
            'pregunta' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['tipo.in' => 'Tipo de pregunta no válido.'];
    }
}
