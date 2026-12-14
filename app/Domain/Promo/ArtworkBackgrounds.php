<?php

namespace App\Domain\Promo;

use App\Models\ArtworkBackground;

/**
 * Kapak oluşturucunun arka planları: hazır sahneler (resources/images/backgrounds)
 * ve admin'in kütüphaneye eklediği fotoğraflar ("lib:{ulid}").
 */
class ArtworkBackgrounds
{
    public const BUILT_IN = ['sunset', 'mountains', 'nebula', 'synthwave', 'city', 'bokeh', 'liquid'];

    public const LIBRARY_PREFIX = 'lib:';

    /**
     * @return list<array{key: string, label: string, thumb: string}>
     */
    public function options(): array
    {
        $library = ArtworkBackground::query()->where('is_active', true)->orderBy('sort')->orderBy('id')->get()
            ->map(fn (ArtworkBackground $background): array => [
                'key' => self::LIBRARY_PREFIX.$background->ulid,
                'label' => $background->name,
                'thumb' => route('panel.artwork.background', $background->ulid),
            ])->all();

        $builtIn = array_map(fn (string $key): array => [
            'key' => $key,
            'label' => (string) __('artwork.backgrounds.'.$key),
            'thumb' => asset('images/backgrounds/'.$key.'.jpg'),
        ], self::BUILT_IN);

        return [...$library, ...$builtIn];
    }

    public function exists(string $key): bool
    {
        return $this->path($key) !== null;
    }

    public function path(string $key): ?string
    {
        if (in_array($key, self::BUILT_IN, true)) {
            return resource_path('images/backgrounds/'.$key.'.jpg');
        }

        if (! str_starts_with($key, self::LIBRARY_PREFIX)) {
            return null;
        }

        return ArtworkBackground::query()
            ->where('is_active', true)
            ->where('ulid', substr($key, strlen(self::LIBRARY_PREFIX)))
            ->first()
            ?->absolutePath();
    }
}
