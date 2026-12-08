<?php

namespace App\Domain\Releases;

use App\Domain\Spotify\SpotifyCatalog;
use App\Domain\Spotify\SpotifyUnavailable;
use App\Enums\ReleaseStatus;
use App\Enums\SpotifyMatchStatus;
use App\Models\Admin;
use App\Models\Platform;
use App\Models\Release;
use App\Models\SpotifyMatch;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\DB;

/**
 * Gönderilmiş ve yayındaki yayınları Spotify'da arar: yayın UPC ile, parçalar ISRC ile.
 * Kesin eşleşme (UPC ya da bütün ISRC'lerin aynı albümde bulunması) kendiliğinden
 * onaylanır: Spotify bağlantısı ve parça kimlikleri yazılır, gönderilmiş yayın
 * "Yayında" olur. Kesin olmayan eşleşme admin'e öneri olarak kalır; reddedilen
 * öneri tekrar gösterilmez.
 */
class SpotifyReleaseTracker
{
    public function __construct(
        private readonly SpotifyCatalog $catalog,
        private readonly ReleaseWorkflow $workflow,
    ) {}

    /**
     * @return int Yeni öneri sayısı
     *
     * @throws SpotifyUnavailable
     */
    public function check(Release $release, bool $autoAccept = true): int
    {
        $release->loadMissing('tracks');
        $created = 0;

        if (filled($release->upc) && ($album = $this->catalog->findAlbumByUpc((string) $release->upc)) !== null) {
            $created += (int) $this->remember($release, [
                'matched_by' => 'upc',
                'track_id' => null,
                'spotify_album_id' => $album->id,
            ], [
                'album_name' => mb_substr($album->name, 0, 300),
                'album_url' => mb_substr($album->url, 0, 300),
            ]);
        }

        foreach ($release->tracks as $track) {
            if (blank($track->isrc) || ($found = $this->catalog->findTrackByIsrc((string) $track->isrc)) === null || $found->albumId === null) {
                continue;
            }

            $created += (int) $this->remember($release, [
                'matched_by' => 'isrc',
                'track_id' => $track->id,
                'spotify_album_id' => $found->albumId,
            ], [
                'album_name' => mb_substr((string) $found->albumName, 0, 300),
                'album_url' => mb_substr((string) $found->albumUrl, 0, 300),
                'spotify_track_id' => $found->id,
            ]);
        }

        $release->forceFill(['spotify_checked_at' => now()])->saveQuietly();

        if ($autoAccept) {
            $this->acceptCertain($release);
        }

        return $created;
    }

    /**
     * Bekleyen öneriler arasında kesin bir albüm varsa onaylar.
     */
    public function acceptCertain(Release $release): ?SpotifyMatch
    {
        $pending = $release->spotifyMatches()->where('status', SpotifyMatchStatus::Pending)->orderBy('id')->get();

        $byUpc = $pending->firstWhere('matched_by', 'upc');
        $isrcAlbums = $pending->where('matched_by', 'isrc')->pluck('spotify_album_id')->unique();
        $match = $byUpc ?? ($isrcAlbums->count() === 1 ? $pending->firstWhere('matched_by', 'isrc') : null);

        if ($match === null) {
            return null;
        }

        $this->accept($match, null);

        return $match;
    }

    /**
     * Öneriyi onaylar: Spotify bağlantısını ekler (varsa günceller), parça kimliklerini
     * yazar ve gönderilmiş yayını "Yayında" yapar. Admin yoksa onay otomatiktir.
     * Parça başka bir albümde (ör. önceden çıkan single) bulunduysa ve kimliği boşsa
     * o kimlik de yazılır; aynı kayıttır ve playlist'lere girebilmesi için gerekir.
     */
    public function accept(SpotifyMatch $match, ?Admin $admin): Release
    {
        return DB::transaction(function () use ($match, $admin): Release {
            $release = $match->release()->lockForUpdate()->firstOrFail();
            $platform = Platform::query()->where('slug', 'spotify')->firstOrFail();

            $release->storeLinks()
                ->firstOrNew(['platform_id' => $platform->id])
                ->fill(['url' => $match->album_url, 'source' => 'spotify', 'confirmed_by' => $admin?->id])
                ->save();

            $release->forceFill(['spotify_album_id' => $match->spotify_album_id])->save();

            $trackMatches = $release->spotifyMatches()
                ->whereNotNull('track_id')->whereNotNull('spotify_track_id')
                ->where('status', '!=', SpotifyMatchStatus::Dismissed)
                ->orderByRaw('spotify_album_id = ? desc', [$match->spotify_album_id])
                ->orderBy('id')
                ->get();
            $written = [];

            foreach ($trackMatches as $item) {
                if (isset($written[$item->track_id])) {
                    continue;
                }

                $written[$item->track_id] = true;
                $query = $item->track();

                if ($item->spotify_album_id !== $match->spotify_album_id) {
                    $query->whereNull('spotify_track_id');
                }

                $query->update(['spotify_track_id' => $item->spotify_track_id]);
            }

            $handled = ['handled_by' => $admin?->id, 'handled_at' => now()];
            $release->spotifyMatches()->where('status', SpotifyMatchStatus::Pending)
                ->where('spotify_album_id', $match->spotify_album_id)
                ->update(['status' => SpotifyMatchStatus::Accepted, ...$handled]);
            $release->spotifyMatches()->where('status', SpotifyMatchStatus::Pending)
                ->update(['status' => SpotifyMatchStatus::Dismissed, ...$handled]);

            if ($release->status === ReleaseStatus::Delivered) {
                $this->workflow->transition($release, ReleaseStatus::Live, $admin ?? new GenericUser(['id' => null]));
            }

            return $release;
        });
    }

    public function dismiss(SpotifyMatch $match, Admin $admin): void
    {
        $match->release->spotifyMatches()
            ->where('status', SpotifyMatchStatus::Pending)
            ->where('spotify_album_id', $match->spotify_album_id)
            ->update(['status' => SpotifyMatchStatus::Dismissed, 'handled_by' => $admin->id, 'handled_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $keys
     * @param  array<string, mixed>  $values
     */
    private function remember(Release $release, array $keys, array $values): bool
    {
        $match = $release->spotifyMatches()->getQuery()->where($keys)->first();

        if ($match !== null) {
            return false;
        }

        $match = new SpotifyMatch([...$keys, ...$values]);
        $match->release()->associate($release);
        $match->save();

        return true;
    }
}
