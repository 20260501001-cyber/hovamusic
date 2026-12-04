<?php

namespace App\Domain\Instagram;

interface InstagramFeed
{
    public function isAvailable(): bool;

    /**
     * En yeni gönderiler, yeniden eskiye.
     *
     * @return list<InstagramMedia>
     *
     * @throws InstagramUnavailable
     */
    public function latest(int $limit): array;

    /**
     * @throws InstagramUnavailable
     */
    public function download(string $url): string;

    /**
     * Uzun ömürlü token'ı 60 gün daha uzatır.
     *
     * @throws InstagramUnavailable
     */
    public function refreshToken(): void;
}
