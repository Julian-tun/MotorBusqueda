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
        ];
    }

    /**
     * @return list<\Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->scalarInput('pdfUrl') === '' && $this->scalarInput('articleUrl') === '' && $this->scalarInput('doi') === '') {
                $validator->errors()->add('pdfUrl', 'Este resultado no tiene PDF directo ni página del artículo para buscar el PDF.');
            }
        }];
    }
}
