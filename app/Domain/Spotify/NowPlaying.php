<?php

namespace App\Domain\Spotify;

use App\Domain\ReleasePages\ReleasePageCover;
use App\Filament\Pages\SpotifySettings;
use App\Models\Track;
use App\Support\Settings;
use Illuminate\Support\Facades\Cache;

/**
 * Hova'nın Spotify hesabında o an çalan parça (ana sayfadaki kutu). Spotify'a en
 * fazla 30 saniyede bir sorulur. Parça Hova kataloğundaysa yayın sayfası da verilir.
 */
class NowPlaying
{
    private const CACHE = 'spotify.now-playing';

    public function __construct(
        private readonly SpotifyAccount $account,
        private readonly Settings $settings,
    ) {}

    public function enabled(): bool
    {
        return $this->settings->get(SpotifySettings::NOW_PLAYING) === '1' && $this->account->isConnected();
    }

    /**
     * @return array{name: string, artists: string, url: string, image: ?string, hova: bool, page: ?string}|null
     */
    public function current(): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $data = Cache::remember(self::CACHE, now()->addSeconds(30), function (): array {
            try {
                $playing = $this->account->currentlyPlaying();
            } catch (SpotifyUnavailable) {
                return [];
            }

            if ($playing === null) {
                return [];
            }

            $track = Track::query()->where('spotify_track_id', $playing['id'])->with('release')->first();
            $release = $track?->release;

            return [
                'name' => $playing['name'],
                'artists' => $playing['artists'],
                'url' => $playing['url'],
                'image' => $playing['image'],
                'hova' => $release !== null,
                'page' => $release?->hasPublicPage() ? route('release-page.show', $release) : null,
            ];
        });

        return $data !== [] ? $data : null;
    }
}
