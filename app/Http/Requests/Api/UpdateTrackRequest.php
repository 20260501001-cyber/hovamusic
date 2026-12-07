<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTrackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'nullable', 'string', 'max:200'],
            'version' => ['sometimes', 'nullable', 'string', 'max:120'],
            'isrc' => ['sometimes', 'nullable', 'string', 'max:20'],
            'explicit' => ['sometimes', 'boolean'],
            'language' => ['sometimes', 'nullable', 'string', 'max:8'],
            'preview_start_sec' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:65535'],
            'lyrics' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'position' => ['sometimes', 'integer', 'min:1', 'max:200'],
            'featuring' => ['sometimes', 'array', 'max:20'],
            'featuring.*' => ['array'],
            'featuring.*.artist' => ['sometimes', 'string', 'size:26'],
            'featuring.*.name' => ['sometimes', 'string', 'max:150'],
            'featuring.*.spotify' => ['sometimes', 'nullable', 'string', 'max:300'],
            'featuring.*.apple' => ['sometimes', 'nullable', 'string', 'max:300'],
            'composers' => ['sometimes', 'array', 'max:20'],
            'composers.*' => ['string', 'max:150'],
            'lyricists' => ['sometimes', 'array', 'max:20'],
            'lyricists.*' => ['string', 'max:150'],
            'producers' => ['sometimes', 'array', 'max:20'],
            'producers.*' => ['string', 'max:150'],
        ];
    }
}
