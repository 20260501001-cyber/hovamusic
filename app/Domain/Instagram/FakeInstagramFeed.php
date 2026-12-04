<?php

namespace App\Domain\Instagram;

/**
 * Testler için: gönderiler ve görsel baytları elle verilir, ağa çıkılmaz.
 */
class FakeInstagramFeed implements InstagramFeed
{
    /** @var list<InstagramMedia> */
    public array $media = [];

    /** @var array<string, string> görsel adresi => bayt */
    public array $images = [];

    public bool $available = true;

    public int $refreshes = 0;

    public function isAvailable(): bool
    {
        return $this->available;
    }

    public function latest(int $limit): array
    {
        if (! $this->available) {
            throw new InstagramUnavailable('Sahte akış kapalı.');
        }

        return array_slice($this->media, 0, $limit);
    }

    public function download(string $url): string
    {
        return $this->images[$url] ?? throw new InstagramUnavailable("Görsel yok: {$url}");
    }

    public function refreshToken(): void
    {
        $this->refreshes++;
    }
}
