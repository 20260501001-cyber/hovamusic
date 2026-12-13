<?php

namespace App\Http\Requests\Panel;

use App\Domain\Promo\ArtworkBackgrounds;
use App\Domain\Promo\ArtworkMaker;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ArtworkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'artist' => ['required', 'string', 'max:120'],
            'template' => ['required', Rule::in(ArtworkMaker::TEMPLATES)],
            'palette' => ['required', Rule::in(array_keys(ArtworkMaker::PALETTES))],
            'background' => ['nullable', 'string', 'max:40', function (string $attribute, mixed $value, Closure $fail): void {
                if (! app(ArtworkBackgrounds::class)->exists((string) $value)) {
                    $fail(__('artwork.errors.background'));
                }
            }],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:20480', 'dimensions:min_width=1000,min_height=1000'],
            'release' => ['nullable', 'string', 'size:26'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => __('artwork.fields.title'),
            'artist' => __('artwork.fields.artist'),
            'template' => __('artwork.fields.template'),
            'palette' => __('artwork.fields.palette'),
            'background' => __('artwork.fields.background'),
            'photo' => __('artwork.fields.photo'),
            'release' => __('artwork.fields.release'),
        ];
    }

    /**
     * Arka plan dosyası: kendi fotoğrafı varsa o, yoksa seçilen arka plan.
     */
    public function backgroundPath(): ?string
    {
        $photo = $this->file('photo');

        if ($photo !== null && $photo->isValid()) {
            return $photo->getRealPath();
        }

        $key = $this->validated('background');

        return is_string($key) && $key !== '' ? app(ArtworkBackgrounds::class)->path($key) : null;
    }
}
