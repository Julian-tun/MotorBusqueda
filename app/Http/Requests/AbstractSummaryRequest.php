<?php

namespace App\Http\Requests;

class AbstractSummaryRequest extends ApiRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['abstract' => ['required', 'string', 'max:50000']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['abstract.required' => 'No llegó el abstract para resumir.'];
    }
}
