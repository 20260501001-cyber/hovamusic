<?php

namespace App\Domain\Instagram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Instagram API (Instagram ile giriş, graph.instagram.com). Profesyonel hesabın
 * kendi gönderilerini okur; yalnızca herkese açık alanlar istenir.
 */
class InstagramGraphFeed implements InstagramFeed
{
    private const API = 'https://graph.instagram.com';

    private const FIELDS = 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp';

    private const MAX_IMAGE_BYTES = 15 * 1024 * 1024;

    public function __construct(private readonly InstagramTokenStore $tokens) {}

    public function isAvailable(): bool
    {
        return $this->tokens->token() !== '';
    }

    public function latest(int $limit): array
    {
        $response = $this->get('/me/media', ['fields' => self::FIELDS, 'limit' => max(1, min($limit, 50))]);

        $items = [];

        foreach ((array) $response->json('data', []) as $item) {
            if (is_array($item) && ($media = InstagramMedia::fromApi($item)) !== null) {
                $items[] = $media;
            }
        }

        return $items;
    }

    public function download(string $url): string
    {
        if (! str_starts_with($url, 'https://')) {
            throw new InstagramUnavailable('Görsel adresi HTTPS değil.');
        }

        try {
            $response = Http::timeout(20)->retry(2, 500, throw: false)->get($url);
        } catch (ConnectionException $e) {
            throw new InstagramUnavailable('Görsel indirilemedi: '.$e->getMessage(), previous: $e);
        }

        $body = $response->body();

        if (! $response->successful() || $body === '' || strlen($body) > self::MAX_IMAGE_BYTES) {
            throw new InstagramUnavailable('Görsel indirilemedi (HTTP '.$response->status().').');
        }

        return $body;
    }

    public function refreshToken(): void
    {
        $token = (string) $this->get('/refresh_access_token', ['grant_type' => 'ig_refresh_token'])->json('access_token', '');

        if ($token === '') {
            throw new InstagramUnavailable('Token yenileme yanıtında access_token yok.');
        }

        $this->tokens->store($token);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function get(string $path, array $query = []): Response
    {
        $token = $this->tokens->token();

        if ($token === '') {
            throw new InstagramUnavailable('Instagram token tanımlı değil.');
        }

        try {
            $response = Http::baseUrl(self::API)
                ->acceptJson()
                ->timeout(15)
                ->retry(2, 500, throw: false)
                ->get($path, $query + ['access_token' => $token]);
        } catch (ConnectionException $e) {
            throw new InstagramUnavailable('Instagram API\'ye bağlanılamadı: '.$e->getMessage(), previous: $e);
        }

        if (! $response->successful()) {
            // Hata gövdesinde token geçmez; yalnızca Meta'nın mesajı loglanır.
            throw new InstagramUnavailable('Instagram API hatası (HTTP '.$response->status().'): '.(string) $response->json('error.message', ''));
        }

        return $response;
    }
}
