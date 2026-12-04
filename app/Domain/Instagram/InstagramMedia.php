<?php

namespace App\Domain\Instagram;

use Carbon\CarbonImmutable;
use Throwable;

final readonly class InstagramMedia
{
    public function __construct(
        public string $id,
        public string $type,
        public ?string $caption,
        public string $permalink,
        public string $imageUrl,
        public CarbonImmutable $postedAt,
    ) {}

    /**
     * Görseli ya da bağlantısı olmayan öğe (ör. telif nedeniyle gizlenen) atlanır.
     * Videolarda kapak karesi kullanılır; API media_url'i her zaman döndürmeyebilir.
     *
     * @param  array<string, mixed>  $item
     */
    public static function fromApi(array $item): ?self
    {
        $id = (string) ($item['id'] ?? '');
        $type = (string) ($item['media_type'] ?? '');
        $permalink = (string) ($item['permalink'] ?? '');
        $image = $type === 'VIDEO'
            ? ($item['thumbnail_url'] ?? null)
            : ($item['media_url'] ?? $item['thumbnail_url'] ?? null);

        if ($id === '' || $permalink === '' || ! is_string($image) || $image === '') {
            return null;
        }

        try {
            $postedAt = CarbonImmutable::parse((string) ($item['timestamp'] ?? ''))->utc();
        } catch (Throwable) {
            return null;
        }

        $caption = isset($item['caption']) && is_string($item['caption']) ? $item['caption'] : null;

        return new self($id, $type, $caption, $permalink, $image, $postedAt);
    }
}
