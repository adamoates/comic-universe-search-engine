<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation for GET /api/marvel/search, with messages copied from
 * api/routes/marvel.js: query required (trimmed, max 200), type in
 * character, comic, series (default character), page a positive integer (default 1).
 */
class MarvelSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('query') && is_string($this->query)) {
            $this->merge(['query' => trim($this->query)]);
        }

        $this->merge([
            'type' => $this->input('type', 'character'),
            'page' => $this->input('page', 1),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'query' => ['required', 'string', 'max:200'],
            'type' => ['in:character,comic,series'],
            'page' => ['integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'query.required' => 'query is required',
            'query.max' => 'query is too long (max 200 chars)',
            'type.in' => 'Invalid type. Allowed: character, comic, series',
            'page.integer' => 'page must be a positive integer',
            'page.min' => 'page must be a positive integer',
        ];
    }
}
