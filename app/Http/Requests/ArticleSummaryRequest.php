<?php

namespace App\Http\Requests;

use Illuminate\Validation\Validator;

class ArticleSummaryRequest extends ApiRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:500'],
            'pdfUrl' => ['nullable', 'string', 'max:2048'],
            'articleUrl' => ['nullable', 'string', 'max:2048'],
            'doi' => ['nullable', 'string', 'max:255'],
            'abstract' => ['nullable', 'string', 'max:20000'],
            'paperId' => ['nullable', 'string', 'max:200'],
            'arxivId' => ['nullable', 'string', 'max:64'],
            'pmcid' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @return list<\Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $sources = ['pdfUrl', 'articleUrl', 'doi', 'arxivId', 'pmcid', 'abstract'];
            if (array_filter($sources, fn (string $field) => $this->scalarInput($field) !== '') === []) {
                $validator->errors()->add('pdfUrl', 'Este resultado no tiene PDF directo ni página del artículo para buscar el PDF.');
            }
        }];
    }
}
