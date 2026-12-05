<?php

namespace App\Domain\Spotify;

use App\Support\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Hova'nın kendi Spotify hesabı (yetkilendirme kodu akışı). Etiket playlist'lerini
 * yönetmek ve "şimdi çalan" bilgisini okumak için kullanılır. Yenileme anahtarı
 * ayarlarda şifreli saklanır; erişim anahtarı kısa süre önbellekte tutulur.
 */
class SpotifyAccount
{
    public const SCOPES = [
        'playlist-modify-public',
        'playlist-modify-private',
        'ugc-image-upload',
        'user-read-currently-playing',
        'user-read-playback-state',
    ];

    private const API = 'https://api.spotify.com/v1';

    private const AUTHORIZE_URL = 'https://accounts.spotify.com/authorize';

    private const TOKEN_URL = 'https://accounts.spotify.com/api/token';

    private const REFRESH = 'spotify_account_token';

    private const NAME = 'spotify_account_name';

    private const ACCESS_CACHE = 'spotify.account.access';

    public function __construct(
        private readonly Settings $settings,
        private readonly string $clientId,
        private readonly string $clientSecret,
    ) {}

    public function isConfigured(): bool
    {
        return $this->clientId !== '' && $this->clientSecret !== '';
    }

    public function isConnected(): bool
    {
        return $this->isConfigured() && $this->refreshToken() !== null;
    }

    public function accountName(): ?string
    {
        $name = (string) $this->settings->get(self::NAME);

        return $name !== '' ? $name : null;
    }

    public function authorizeUrl(string $redirectUri, string $state): string
    {
        return self::AUTHORIZE_URL.'?'.http_build_query([
            'client_id' => $this->clientId,
            'response_type' => 'code',
            'redirect_uri' => $redirectUri,
            'scope' => implode(' ', self::SCOPES),
            'state' => $state,
            'show_dialog' => 'true',
        ]);
    }

    /**
     * @throws SpotifyUnavailable
     */
    public function connect(string $code, string $redirectUri): string
    {
        $response = $this->tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirectUri]);
        $refresh = (string) $response->json('refresh_token');

        if ($refresh === '') {
            throw new SpotifyUnavailable('Spotify yenileme anahtarı vermedi.');
        }

        $this->settings->put([self::REFRESH => Crypt::encryptString($refresh)]);
        Cache::put(self::ACCESS_CACHE, (string) $response->json('access_token'), now()->addSeconds(max(60, (int) $response->json('expires_in', 3600) - 60)));

        $me = $this->request('get', '/me')->json();
        $name = (string) ($me['display_name'] ?? $me['id'] ?? '');
        $this->settings->put([self::NAME => mb_substr($name, 0, 120)]);

        return $name;
    }

    public function disconnect(): void
    {
        $this->settings->put([self::REFRESH => '', self::NAME => '']);
        Cache::forget(self::ACCESS_CACHE);
    }

    /**
     * @throws SpotifyUnavailable
     */
    public function createPlaylist(string $name, string $description): string
    {
        $id = (string) $this->request('post', '/me/playlists', ['name' => $name, 'description' => $description, 'public' => true])->json('id');

        if ($id === '') {
            throw new SpotifyUnavailable('Playlist oluşturulamadı.');
        }

        return $id;
    }

    /**
     * @throws SpotifyUnavailable
     */
    public function updatePlaylistDetails(string $playlistId, string $name, string $description): void
    {
        $this->request('put', '/playlists/'.rawurlencode($playlistId), ['name' => $name, 'description' => $description]);
    }

    /**
     * Playlist'teki parça adresleri (spotify:track:...), sırasıyla.
     *
     * @return list<string>
     *
     * @throws SpotifyUnavailable
     */
    public function playlistUris(string $playlistId): array
    {
        $uris = [];
        $offset = 0;

        do {
            $page = $this->request('get', '/playlists/'.rawurlencode($playlistId).'/items', query: ['limit' => 100, 'offset' => $offset])->json();

            foreach ((array) ($page['items'] ?? []) as $row) {
                // Şubat 2026'da "track" alanı "item" oldu; ikisi de okunur.
                $uri = $row['item']['uri'] ?? $row['track']['uri'] ?? null;

                if (is_string($uri)) {
                    $uris[] = $uri;
                }
            }

            $offset += 100;
        } while (! empty($page['next']) && $offset < 1000);

        return $uris;
    }

    /**
     * Playlist içeriğini verilen sırayla değiştirir (en fazla 100 parça).
     *
     * @param  list<string>  $uris
     *
     * @throws SpotifyUnavailable
     */
    public function replacePlaylist(string $playlistId, array $uris): void
    {
        $this->request('put', '/playlists/'.rawurlencode($playlistId).'/items', ['uris' => array_slice($uris, 0, 100)]);
    }

    /**
     * @throws SpotifyUnavailable
     */
    public function uploadPlaylistCover(string $playlistId, string $jpeg): void
    {
        $this->send(fn (PendingRequest $http): Response => $http
            ->withBody(base64_encode($jpeg), 'image/jpeg')
            ->put(self::API.'/playlists/'.rawurlencode($playlistId).'/images'), '/images');
    }

    /**
     * Hesapta o an çalan parça; çalmıyorsa null.
     *
     * @return array{id: string, name: string, artists: string, url: string, image: ?string}|null
     *
     * @throws SpotifyUnavailable
     */
    public function currentlyPlaying(): ?array
    {
        $response = $this->request('get', '/me/player/currently-playing');

        if ($response->status() === 204 || ! $response->json('is_playing')) {
            return null;
        }

        $item = $response->json('item');

        if (! is_array($item) || ($item['type'] ?? null) !== 'track' || ! isset($item['id'], $item['name'])) {
            return null;
        }

        return [
            'id' => (string) $item['id'],
            'name' => (string) $item['name'],
            'artists' => collect($item['artists'] ?? [])->pluck('name')->filter()->implode(', '),
            'url' => (string) ($item['external_urls']['spotify'] ?? 'https://open.spotify.com/track/'.$item['id']),
            'image' => $item['album']['images'][1]['url'] ?? $item['album']['images'][0]['url'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, mixed>  $query
     *
     * @throws SpotifyUnavailable
     */
    private function request(string $method, string $path, array $body = [], array $query = []): Response
    {
        return $this->send(function (PendingRequest $http) use ($method, $path, $body, $query): Response {
            $url = self::API.$path.($query !== [] ? '?'.http_build_query($query) : '');

            return $method === 'get' ? $http->acceptJson()->get($url) : $http->acceptJson()->{$method}($url, $body);
        }, $path);
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     *
     * @throws SpotifyUnavailable
     */
    private function send(callable $call, string $path): Response
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                $response = $call(Http::timeout(15)->withToken($this->accessToken()));
            } catch (ConnectionException $e) {
                throw new SpotifyUnavailable('Spotify\'a bağlanılamadı.', previous: $e);
            }

            if ($response->status() === 401 && $attempt === 1) {
                Cache::forget(self::ACCESS_CACHE);

                continue;
            }

            if ($response->status() === 429 && $attempt === 1 && (int) $response->header('Retry-After') <= 5) {
                sleep(max(1, (int) $response->header('Retry-After')));

                continue;
            }

            if ($response->successful()) {
                return $response;
            }

            Log::warning('Spotify hesap isteği başarısız.', ['path' => $path, 'status' => $response->status(), 'body' => mb_substr($response->body(), 0, 300)]);

            throw new SpotifyUnavailable('Spotify isteği başarısız ('.$response->status().').');
        }
    }

    /**
     * @throws SpotifyUnavailable
     */
    private function accessToken(): string
    {
        $cached = Cache::get(self::ACCESS_CACHE);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $refresh = $this->refreshToken() ?? throw new SpotifyUnavailable('Spotify hesabı bağlı değil.');
        $response = $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $refresh]);

        // Spotify bazen yeni bir yenileme anahtarı verir; o saklanır.
        if (($new = (string) $response->json('refresh_token')) !== '') {
            $this->settings->put([self::REFRESH => Crypt::encryptString($new)]);
        }

        $token = (string) $response->json('access_token');
        Cache::put(self::ACCESS_CACHE, $token, now()->addSeconds(max(60, (int) $response->json('expires_in', 3600) - 60)));

        return $token;
    }

    /**
     * @param  array<string, string>  $form
     *
     * @throws SpotifyUnavailable
     */
    private function tokenRequest(array $form): Response
    {
        try {
            $response = Http::timeout(15)->asForm()->withBasicAuth($this->clientId, $this->clientSecret)->post(self::TOKEN_URL, $form);
        } catch (ConnectionException $e) {
            throw new SpotifyUnavailable('Spotify\'a bağlanılamadı.', previous: $e);
        }

        if (! $response->successful() || (string) $response->json('access_token') === '') {
            Log::warning('Spotify hesap anahtarı alınamadı.', ['status' => $response->status(), 'error' => $response->json('error')]);

            throw new SpotifyUnavailable('Spotify hesap anahtarı alınamadı.');
        }

        return $response;
    }

    private function refreshToken(): ?string
    {
        $stored = (string) $this->settings->get(self::REFRESH);

        if ($stored === '') {
            return null;
        }

        try {
            return Crypt::decryptString($stored);
        } catch (Throwable) {
            return null;
        }
    }
}
