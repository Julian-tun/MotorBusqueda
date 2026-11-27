<?php

namespace App\Http\Requests;

use App\Actions\CompareArticles;
use App\Support\PaperId;

class CompareRequest extends ApiRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'paperIds' => ['required', 'array', 'min:2', 'max:'.CompareArticles::MAX_ARTICLES],
            'paperIds.*' => ['required', 'string', 'max:'.PaperId::MAX_LENGTH, 'regex:/^[A-Za-z0-9_.:\-]+$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'paperIds.required' => 'Selecciona al menos 2 artículos para comparar.',
            'paperIds.array' => 'paperIds debe ser una lista.',
            'paperIds.min' => 'Selecciona al menos 2 artículos para comparar.',
            'paperIds.max' => 'Puedes comparar como máximo '.CompareArticles::MAX_ARTICLES.' artículos.',
            'paperIds.*.string' => 'Identificador de artículo no válido.',
            'paperIds.*.regex' => 'Identificador de artículo no válido.',
            'paperIds.*.max' => 'Identificador de artículo no válido.',
        ];
    }

    /**
     * @return list<string>
     */
    public function paperIds(): array
    {
        return array_values(array_map('strval', (array) $this->input('paperIds', [])));
    }
}
