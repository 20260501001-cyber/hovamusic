<?php

namespace App\Http\Controllers\Site;

use App\Domain\ReleasePages\ReleasePageCover;
use App\Domain\Spotify\SpotifyAlbum;
use App\Domain\Spotify\SpotifyCatalog;
use App\Domain\Spotify\SpotifyUnavailable;
use App\Enums\ReleaseStatus;
use App\Http\Controllers\Controller;
use App\Models\Artist;
use App\Models\Release;
use App\Support\Seo\SeoFactory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;

/**
 * Herkese açık sanatçı sayfası: Hova'daki yayınları ve Spotify'daki tüm diskografisi.
 * Sanatçının herkese açık en az bir yayını yoksa sayfa yoktur.
 */
class ArtistPageController extends Controller
{
    public function __invoke(Artist $artist, SeoFactory $seoFactory, ReleasePageCover $covers, SpotifyCatalog $catalog): View
    {
        $releases = Release::query()
            ->whereHas('artists', fn ($query) => $query->where('artist_id', $artist->id))
            ->whereIn('status', [ReleaseStatus::Approved, ReleaseStatus::Delivered, ReleaseStatus::Live])
            ->whereNotNull('release_date')
            ->with(['cover', 'artists'])
            ->orderByDesc('release_date')
            ->get();

        abort_if($releases->isEmpty(), 404);

        $hovaAlbumIds = $releases->pluck('spotify_album_id')->filter()->all();
        $discography = $artist->spotify_artist_id ? $this->discography($catalog, $artist->spotify_artist_id) : [];
        $discography = array_values(array_filter($discography, fn (array $album): bool => ! in_array($album['id'], $hovaAlbumIds, true)));

        $seo = $seoFactory->make($artist->name, __('site.artist_page.description', ['name' => $artist->name]));
        $seo->canonical = route('artist-page.show', $artist);
        $seo->ogImage = $artist->spotify_image_url;
        $seo->ogType = 'profile';
        $seo->noindex = ! $releases->contains(fn (Release $release): bool => $release->status === ReleaseStatus::Live);
        $seo->breadcrumbs = [];

        return view('site.artist-page', [
            'seo' => $seo,
            'artist' => $artist,
            'releases' => $releases->map(fn (Release $release): array => [
                'url' => route('release-page.show', $release),
                'title' => $release->displayTitle(),
                'type' => $release->type?->label(),
                'year' => $release->release_date?->format('Y'),
                'cover' => $covers->url($release),
                'live' => $release->status === ReleaseStatus::Live,
            ]),
            'discography' => $discography,
            'spotifyUrl' => $artist->spotify_url ?: ($artist->spotify_artist_id ? 'https://open.spotify.com/artist/'.$artist->spotify_artist_id : null),
        ]);
    }

    /**
     * @return list<array{id: string, name: string, url: string, image: ?string, year: ?string, type: ?string}>
     */
    private function discography(SpotifyCatalog $catalog, string $spotifyId): array
    {
        $key = 'spotify.artist-albums.'.md5($spotifyId);
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

        try {
            $albums = array_map(fn (SpotifyAlbum $album): array => $album->toArray(), $catalog->isAvailable() ? $catalog->artistAlbums($spotifyId) : []);
        } catch (SpotifyUnavailable) {
            // Spotify yanıt vermezse sayfa Hova yayınlarıyla açılır; kısa süre sonra yeniden denenir.
            Cache::put($key, [], now()->addMinutes(10));

            return [];
        }

        Cache::put($key, $albums, now()->addHours(12));

        return $albums;
    }
}
