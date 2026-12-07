<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Yayın alanları. Biçim denetlenir; eksiklik ve tutarlılık gönderim öncesi
 * doğrulama uç noktasında raporlanır (taslak serbestçe kaydedilir).
 */
class UpdateReleaseRequest extends FormRequest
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
            'type' => ['sometimes', 'nullable', 'string', 'in:single,ep,album'],
            'title' => ['sometimes', 'nullable', 'string', 'max:200'],
            'version' => ['sometimes', 'nullable', 'string', 'max:120'],
            'label_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'primary_artists' => ['sometimes', 'array', 'max:10'],
            'primary_artists.*' => ['string', 'size:26'],
            'featuring' => ['sometimes', 'array', 'max:20'],
            'featuring.*' => ['array'],
            'featuring.*.artist' => ['sometimes', 'string', 'size:26'],
            'featuring.*.name' => ['sometimes', 'string', 'max:150'],
            'featuring.*.spotify' => ['sometimes', 'nullable', 'string', 'max:300'],
            'featuring.*.apple' => ['sometimes', 'nullable', 'string', 'max:300'],
            'genre_id' => ['sometimes', 'nullable', 'integer'],
            'subgenre_id' => ['sometimes', 'nullable', 'integer'],
            'language' => ['sometimes', 'nullable', 'string', 'max:8'],
            'release_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'original_release_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'p_line' => ['sometimes', 'nullable', 'string', 'max:200'],
            'c_line' => ['sometimes', 'nullable', 'string', 'max:200'],
            'upc' => ['sometimes', 'nullable', 'string', 'max:20'],
            'explicit' => ['sometimes', 'boolean'],
            'platforms' => ['sometimes'],
            'platforms.*' => ['integer'],
            'territory_mode' => ['sometimes', 'string', 'in:worldwide,include,exclude'],
            'territories' => ['sometimes', 'nullable', 'array', 'max:260'],
            'territories.*' => ['string', 'size:2'],
        ];
    }
}
