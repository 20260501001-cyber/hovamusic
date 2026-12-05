<?php

namespace App\Domain\Playlists;

use App\Domain\Spotify\SpotifyAccount;
use App\Domain\Spotify\SpotifyUnavailable;
use App\Enums\ReleaseStatus;
use App\Models\Genre;
use App\Models\LabelPlaylist;
use App\Models\Release;
use App\Models\Track;
use App\Support\Images\Canvas;
use Illuminate\Support\Collection;

/**
 * Hova playlist'lerini Hova'nın Spotify hesabında güncel tutar: yayındaki ve
 * Spotify'da bulunmuş parçalardan en yenileri, sanatçı başına sınırla. Kapak,
 * playlist'in başındaki yayınların kapaklarından otomatik kolajdır.
 */
class LabelPlaylists
{
    private const COVER_SIZE = 640;

    /** Spotify kapak sınırı 256 KB (base64 öncesi pay bırakılır). */
    private const COVER_MAX_BYTES = 180_000;

    public function __construct(private readonly SpotifyAccount $spotify) {}

    /**
     * @throws SpotifyUnavailable
     */
    public function publish(LabelPlaylist $playlist): void
    {
        if ($playlist->spotify_playlist_id === null) {
            $playlist->spotify_playlist_id = $this->spotify->createPlaylist($playlist->name, $this->description($playlist));
            $playlist->save();
        } else {
            $this->spotify->updatePlaylistDetails($playlist->spotify_playlist_id, $playlist->name, $this->description($playlist));
        }
    }

    /**
     * Playlist'i hedef listeyle eşitler; değişiklik olduysa true.
     *
     * @throws SpotifyUnavailable
     */
    public function sync(LabelPlaylist $playlist): bool
    {
        if ($playlist->spotify_playlist_id === null) {
            $this->publish($playlist);
        }

        $tracks = $this->desiredTracks($playlist);
        $uris = $tracks->map(fn (Track $track): string => 'spotify:track:'.$track->spotify_track_id)->values()->all();
        $changed = $this->spotify->playlistUris((string) $playlist->spotify_playlist_id) !== $uris;

        if ($changed) {
            $this->spotify->replacePlaylist((string) $playlist->spotify_playlist_id, $uris);
        }

        $releases = $tracks->pluck('release')->unique('id')->take(4)->values();
        $coverKey = hash('sha256', $playlist->name.'|'.$releases->pluck('ulid')->implode(','));

        if ($playlist->auto_cover && $releases->isNotEmpty() && $playlist->cover_key !== $coverKey) {
            $this->spotify->uploadPlaylistCover((string) $playlist->spotify_playlist_id, $this->cover($playlist, $releases));
            $playlist->forceFill(['cover_key' => $coverKey, 'cover_updated_at' => now()]);
        }

        $playlist->forceFill([
            'track_count' => count($uris),
            'tracks_hash' => hash('sha256', implode(',', $uris)),
            'synced_at' => now(),
            'last_error' => null,
        ])->save();

        return $changed;
    }

    /**
     * En yeni yayınlardan parçalar: yayın tarihi yeniden eskiye, albüm sırasıyla.
     * Bir sanatçının bir playlist'i doldurmaması için sanatçı başına sınır uygulanır.
     *
     * @return Collection<int, Track>
     */
    public function desiredTracks(LabelPlaylist $playlist): Collection
    {
        $genreIds = $playlist->genre_id !== null
            ? Genre::query()->where('id', $playlist->genre_id)->orWhere('parent_id', $playlist->genre_id)->pluck('id')->all()
            : null;

        $candidates = Track::query()
            ->select('tracks.*')
            ->join('releases', 'releases.id', '=', 'tracks.release_id')
            ->whereNull('releases.deleted_at')
            ->where('releases.status', ReleaseStatus::Live)
            ->whereDate('releases.release_date', '<=', today())
            ->whereNotNull('tracks.spotify_track_id')
            ->when($genreIds !== null, fn ($query) => $query->where(fn ($q) => $q->whereIn('releases.genre_id', $genreIds)->orWhereIn('releases.subgenre_id', $genreIds)))
            ->orderByDesc('releases.release_date')
            ->orderByDesc('releases.id')
            ->orderBy('tracks.position')
            ->limit($playlist->max_tracks * 6)
            ->with(['release.cover', 'release.artists'])
            ->get();

        $perArtist = [];

        return $candidates->filter(function (Track $track) use (&$perArtist, $playlist): bool {
            $artist = mb_strtolower((string) ($track->release->artists->first()?->name ?? $track->release_id));
            $perArtist[$artist] = ($perArtist[$artist] ?? 0) + 1;

            return $perArtist[$artist] <= max(1, $playlist->max_per_artist);
        })->unique('spotify_track_id')->take(min(100, max(1, $playlist->max_tracks)))->values();
    }

    /**
     * 2x2 kapak kolajı ve altta playlist adı.
     *
     * @param  Collection<int, Release>  $releases
     */
    public function cover(LabelPlaylist $playlist, Collection $releases): string
    {
        $size = self::COVER_SIZE;
        $canvas = new Canvas($size, $size);
        $paths = $releases->map(fn ($release): ?string => $release->cover?->isValid() ? $release->cover->absolutePath() : null)->filter()->values();

        if ($paths->count() >= 4) {
            $half = intdiv($size, 2);
            foreach ($paths->take(4) as $i => $path) {
                $canvas->placeSquare($path, ($i % 2) * $half, intdiv($i, 2) * $half, $half);
            }
        } elseif ($paths->isNotEmpty()) {
            $canvas->placeSquare($paths->first(), 0, 0, $size);
        }

        // Ad iki satıra taşıyorsa blok yukarı kayar.
        $lift = $canvas->textWidth($playlist->name, 40) > $size - 80 ? 70 : 0;
        $canvas->shade((int) ($size * 0.4), $size, 'bg', 120);
        $canvas->rect(40, $size - 160 - $lift, 96, $size - 154 - $lift, 'accent');
        $canvas->text('HOVA MUSIC', 40, $size - 120 - $lift, 16, 'accent_tint');
        $canvas->text($playlist->name, 40, $size - 60 - $lift, 40, 'ink', $size - 80, 2);

        foreach ([85, 75, 65, 55] as $quality) {
            $jpeg = $canvas->jpeg($quality);

            if (strlen($jpeg) <= self::COVER_MAX_BYTES) {
                return $jpeg;
            }
        }

        return $jpeg;
    }

    private function description(LabelPlaylist $playlist): string
    {
        return $playlist->description ?: __('playlists.default_description');
    }
}
