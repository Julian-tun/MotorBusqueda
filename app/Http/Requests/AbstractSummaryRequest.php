<?php

namespace App\Http\Requests;

class AbstractSummaryRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['abstract' => ['required', 'string', 'max:50000']];
    }

    public function messages(): array
    {
        return ['abstract.required' => 'No llegó el abstract para resumir.'];
    }
}
