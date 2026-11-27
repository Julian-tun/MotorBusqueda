<?php

namespace App\Http\Requests;

use App\Data\SearchFilters;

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
            'desde' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'hasta' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'orden' => ['nullable', 'string', 'in:relevance,recent,cited'],
            'traducir' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'query.required' => 'Escribe un tema de búsqueda.',
            'desde.*' => 'El año inicial debe estar entre 1900 y 2100.',
            'hasta.*' => 'El año final debe estar entre 1900 y 2100.',
            'orden.in' => 'Orden no válido.',
        ];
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

    public function filters(): SearchFilters
    {
        return SearchFilters::make(
            $this->openAccess(),
            $this->filled('desde') ? (int) $this->input('desde') : null,
            $this->filled('hasta') ? (int) $this->input('hasta') : null,
            $this->filled('orden') ? (string) $this->input('orden') : null,
        );
    }

    /**
     * Traducir al inglés las búsquedas en español (más resultados).
     */
    public function translate(): bool
    {
        return $this->boolean('traducir');
    }

    public function limit(): int
    {
        return (int) $this->input('limit', 15);
    }
}
