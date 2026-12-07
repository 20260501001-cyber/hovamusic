<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class SubmitReleaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Hak beyanlarının her biri açıkça true gönderilmeli (kullanıcının kendi beyanı).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return collect(array_keys((array) config('hova.consents.release')))
            ->mapWithKeys(fn (string $key): array => ["declarations.{$key}" => ['required', 'accepted']])
            ->put('declarations', ['required', 'array'])
            ->all();
    }
}
