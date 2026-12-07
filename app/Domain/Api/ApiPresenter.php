<?php

namespace App\Domain\Api;

use App\Enums\ReleaseStatus;
use App\Models\Artist;
use App\Models\MediaFile;
use App\Models\Release;
use App\Models\ReleaseStatusLog;
use App\Models\Track;
use App\Models\UploadSession;
use BackedEnum;

/**
 * API yanıtlarının ve webhook gövdelerinin JSON biçimi. Dışarıya yalnızca ulid
 * kimlikler çıkar; sıralı veritabanı kimlikleri yalnızca tür/platform gibi sabit
 * başvuru listelerinde kullanılır.
 */
final class ApiPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function artist(Artist $artist): array
    {
        return [
            'id' => $artist->ulid,
            'name' => $artist->name,
            'spotify_artist_id' => $artist->spotify_artist_id,
            'apple_music_id' => $artist->apple_music_id,
            'create_new_spotify' => (bool) $artist->create_new_spotify,
            'create_new_apple' => (bool) $artist->create_new_apple,
            'public_url' => route('artist-page.show', $artist),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function release(Release $release, bool $withTracks = true): array
    {
        $release->loadMissing(['artists.artist', 'cover', 'platforms', 'storeLinks.platform', 'statusLogs']);

        return [
            'id' => $release->ulid,
            'status' => $release->status->value,
            'status_label' => $release->status->label(),
            'editable' => $release->isEditable(),
            'type' => $release->type?->value,
            'title' => $release->title,
            'version' => $release->version,
            'display_title' => $release->displayTitle(),
            'artists' => $release->artists->sortBy(fn ($credit): string => (self::role($credit->role) === 'primary' ? '0' : '1').str_pad((string) $credit->position, 4, '0', STR_PAD_LEFT))->map(fn ($credit): array => [
                'role' => self::role($credit->role),
                'name' => $credit->name,
                'artist_id' => $credit->artist?->ulid,
            ])->values()->all(),
            'label_name' => $release->label_name,
            'genre_id' => $release->genre_id,
            'subgenre_id' => $release->subgenre_id,
            'language' => $release->language,
            'release_date' => $release->release_date?->format('Y-m-d'),
            'original_release_date' => $release->original_release_date?->format('Y-m-d'),
            'p_line' => $release->p_line,
            'c_line' => $release->c_line,
            'upc' => $release->upc,
            'explicit' => (bool) $release->explicit,
            'territory_mode' => $release->territory_mode->value,
            'territories' => array_values($release->territories ?? []),
            'platforms' => $release->platforms->pluck('id')->all(),
            'cover' => self::media($release->cover),
            'review_note' => self::reviewNote($release),
            'store_links' => $release->status === ReleaseStatus::Live
                ? $release->storeLinks->map(fn ($link): array => ['platform' => $link->platform?->name, 'url' => $link->url])->values()->all()
                : [],
            'spotify_album_id' => $release->spotify_album_id,
            'public_url' => $release->hasPublicPage() ? route('release-page.show', $release) : null,
            'tracks' => $withTracks ? $release->tracks()->with(['audio', 'artists.artist', 'credits'])->orderBy('position')->get()->map(fn (Track $track): array => self::track($track))->all() : null,
            'submitted_at' => $release->submitted_at?->toIso8601String(),
            'created_at' => $release->created_at?->toIso8601String(),
            'updated_at' => $release->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function track(Track $track): array
    {
        $track->loadMissing(['audio', 'artists.artist', 'credits']);

        return [
            'id' => $track->ulid,
            'position' => $track->position,
            'title' => $track->title,
            'version' => $track->version,
            'isrc' => $track->isrc,
            'isrc_source' => $track->isrc_source?->value,
            'explicit' => (bool) $track->explicit,
            'language' => $track->language,
            'preview_start_sec' => $track->preview_start_sec,
            'duration_ms' => $track->duration_ms,
            'featuring' => $track->artists->map(fn ($credit): array => ['name' => $credit->name, 'artist_id' => $credit->artist?->ulid])->values()->all(),
            'composers' => $track->credits->where('role', 'composer')->sortBy('position')->pluck('name')->values()->all(),
            'lyricists' => $track->credits->where('role', 'lyricist')->sortBy('position')->pluck('name')->values()->all(),
            'producers' => $track->credits->where('role', 'producer')->sortBy('position')->pluck('name')->values()->all(),
            'audio' => self::media($track->audio),
            'spotify_track_id' => $track->spotify_track_id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function upload(UploadSession $session): array
    {
        return [
            'id' => $session->ulid,
            'status' => $session->status->value,
            'file_name' => $session->file_name,
            'size' => $session->total_size,
            'offset' => $session->received_bytes,
            'expires_at' => $session->expires_at?->toIso8601String(),
            'upload_url' => route('api.uploads.update', $session),
            'media' => self::media($session->mediaFile),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function media(?MediaFile $media): ?array
    {
        if ($media === null) {
            return null;
        }

        return [
            'status' => $media->validation_status->value,
            'file_name' => $media->original_name,
            'errors' => array_values((array) ($media->validation_errors ?? [])),
        ];
    }

    private static function role(mixed $role): string
    {
        return $role instanceof BackedEnum ? (string) $role->value : (string) $role;
    }

    /**
     * Ret ya da düzeltme talebinde inceleme ekibinin notu.
     */
    private static function reviewNote(Release $release): ?string
    {
        if (! in_array($release->status, [ReleaseStatus::Rejected, ReleaseStatus::NeedsChanges], true)) {
            return null;
        }

        /** @var ReleaseStatusLog|null $log */
        $log = $release->statusLogs->where('to_status', $release->status)->sortByDesc('id')->first();

        return $log?->note;
    }
}
