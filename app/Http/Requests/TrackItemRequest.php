<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation for POST /api/releases/track, with messages copied from
 * api/routes/releases.js. Accepts the Express camelCase fields
 * (comicVineId, resourceType) during the transition and maps them to the
 * snake_case columns in prepareForValidation(); an image object is
 * reduced to its medium_url (or small_url) string.
 */
class TrackItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('comic_vine_id') && $this->has('comicVineId')) {
            $this->merge(['comic_vine_id' => $this->input('comicVineId')]);
        }

        if (! $this->has('resource_type') && $this->has('resourceType')) {
            $this->merge(['resource_type' => $this->input('resourceType')]);
        }

        if (is_array($this->input('image'))) {
            $this->merge([
                'image' => $this->input('image')['medium_url']
                    ?? $this->input('image')['small_url']
                    ?? null,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'comic_vine_id' => ['required', 'regex:/^\d{1,20}$/'],
            'resource_type' => ['required', 'in:volume,character,story_arc'],
            'name' => ['required', 'string', 'max:255'],
            'image' => ['nullable', 'string', 'max:2048'],
            'publisher' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'comic_vine_id.required' => 'comicVineId, resourceType, and name are required',
            'resource_type.required' => 'comicVineId, resourceType, and name are required',
            'name.required' => 'comicVineId, resourceType, and name are required',
            'resource_type.in' => 'Invalid resourceType. Allowed: volume, character, story_arc',
            'comic_vine_id.regex' => 'comicVineId must be a numeric Comic Vine id',
        ];
    }
}
