<?php

namespace App\Http\Requests;

class SearchRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        // Compatibilidad: el legado aceptaba `query` o `q`.
        if (! $this->filled('query') && $this->filled('q')) {
            $this->merge(['query' => $this->input('q')]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'query' => ['required', 'string', 'max:300'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
            'abierto' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['query.required' => 'Escribe un tema de búsqueda.'];
    }

    public function searchQuery(): string
    {
        return $this->scalarInput('query');
    }

    /**
     * Solo artículos de acceso abierto (descargables). Desactivado por defecto en la API.
     */
    public function openAccess(): bool
    {
        return $this->boolean('abierto');
    }

    public function limit(): int
    {
        return (int) $this->input('limit', 15);
    }
}
