<?php

namespace App\Domain\Api;

use App\Domain\Isrc\IsrcAllocator;
use App\Domain\Media\ChunkedUploads;
use App\Domain\Releases\ArtistCredits;
use App\Enums\AccountType;
use App\Enums\CreditRole;
use App\Enums\IsrcSource;
use App\Enums\ReleaseType;
use App\Enums\TerritoryMode;
use App\Enums\UploadStatus;
use App\Models\Genre;
use App\Models\Platform;
use App\Models\Release;
use App\Models\Track;
use App\Models\UploadSession;
use App\Models\User;
use App\Rules\Isrc;
use App\Support\Locale\Countries;
use App\Support\Locale\Languages;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * API ile yayın ve parça düzenleme. Paneldeki sihirbazla aynı kaydetme kurallarını
 * uygular: alanlar taslak olarak serbestçe kaydedilir, eksikler gönderim öncesi
 * ReleaseValidator ile raporlanır. Yalnızca gönderilen alanlar değişir.
 */
class ReleaseEditor
{
    public const MAX_CREDITS = 20;

    private const CREDIT_FIELDS = [
        'composers' => CreditRole::Composer,
        'lyricists' => CreditRole::Lyricist,
        'producers' => CreditRole::Producer,
    ];

    public function __construct(private readonly IsrcAllocator $isrc) {}

    public function create(User $user): Release
    {
        $release = new Release(['label_name' => config('hova.default_label')]);
        $release->user()->associate($user);
        $release->save();
        $release->platforms()->sync(Platform::query()->active()->pluck('id'));

        return $release;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string> Alan → hata (kaydedilemeyen değerler)
     */
    public function updateRelease(Release $release, User $user, array $data): array
    {
        $errors = [];

        DB::transaction(function () use ($release, $user, $data, &$errors): void {
            if (array_key_exists('type', $data)) {
                $release->type = ReleaseType::tryFrom((string) $data['type']);
            }

            foreach (['title' => 200, 'version' => 120, 'p_line' => 200, 'c_line' => 200] as $field => $max) {
                if (array_key_exists($field, $data)) {
                    $release->{$field} = $this->clean($data[$field], $max);
                }
            }

            if (array_key_exists('label_name', $data) && $user->account_type === AccountType::Label) {
                $release->label_name = $this->clean($data['label_name'], 150) ?? config('hova.default_label');
            }

            if (array_key_exists('genre_id', $data) || array_key_exists('subgenre_id', $data)) {
                $genre = Genre::query()->active()->topLevel()->find((int) ($data['genre_id'] ?? $release->genre_id));
                $subgenre = $genre?->children()->active()->find((int) ($data['subgenre_id'] ?? $release->subgenre_id));
                $release->genre_id = $genre?->id;
                $release->subgenre_id = $subgenre?->id;
            }

            if (array_key_exists('language', $data)) {
                $release->language = in_array($data['language'], Languages::codes(), true) ? $data['language'] : null;
            }

            foreach (['release_date', 'original_release_date'] as $field) {
                if (array_key_exists($field, $data)) {
                    $release->{$field} = $this->date($data[$field]);
                }
            }

            if (array_key_exists('upc', $data)) {
                $digits = preg_replace('/\D/', '', (string) $data['upc']);

                if (strlen($digits) > 13) {
                    $errors['upc'] = __('release.validation.upc_format', ['length' => strlen($digits)]);
                } else {
                    $release->upc = $digits !== '' ? $digits : null;
                }
            }

            if (array_key_exists('explicit', $data)) {
                $release->explicit = (bool) $data['explicit'];
            }

            if (array_key_exists('territory_mode', $data)) {
                $release->territory_mode = TerritoryMode::tryFrom((string) $data['territory_mode']) ?? TerritoryMode::Worldwide;
            }

            if (array_key_exists('territories', $data)) {
                $valid = array_values(array_intersect(Countries::codes(), array_map('strtoupper', array_filter((array) $data['territories'], 'is_string'))));
                $release->territories = $valid === [] ? null : $valid;
            }

            $release->save();

            if (array_key_exists('platforms', $data)) {
                $ids = $data['platforms'] === 'all'
                    ? Platform::query()->active()->pluck('id')->all()
                    : Platform::query()->active()->whereIn('id', array_map('intval', array_filter((array) $data['platforms'], 'is_scalar')))->pluck('id')->all();
                $release->platforms()->sync($ids);
            }

            if (array_key_exists('primary_artists', $data) || array_key_exists('featuring', $data)) {
                $release->loadMissing('artists.artist');
                $primary = array_key_exists('primary_artists', $data)
                    ? array_values(array_filter((array) $data['primary_artists'], 'is_string'))
                    : $release->artists->where('role', 'primary')->map(fn ($credit) => $credit->artist?->ulid)->filter()->values()->all();
                $featuring = array_key_exists('featuring', $data)
                    ? $this->featuringEntries((array) $data['featuring'])
                    : ArtistCredits::featuringForm($release->artists);

                $credits = ArtistCredits::resolve($user, $primary, $featuring);
                $errors += $credits->errors;
                $release->artists()->delete();
                $release->artists()->createMany($credits->rows);
            }
        });

        return $errors;
    }

    public function addTrack(Release $release): Track
    {
        return $release->tracks()->create([
            'position' => (int) $release->tracks()->max('position') + 1,
            'language' => $release->language,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public function updateTrack(Track $track, User $user, array $data): array
    {
        $errors = [];

        DB::transaction(function () use ($track, $user, $data, &$errors): void {
            foreach (['title' => 200, 'version' => 120] as $field => $max) {
                if (array_key_exists($field, $data)) {
                    $track->{$field} = $this->clean($data[$field], $max);
                }
            }

            if (array_key_exists('explicit', $data)) {
                $track->explicit = (bool) $data['explicit'];
            }

            if (array_key_exists('language', $data)) {
                $track->language = in_array($data['language'], Languages::codes(), true) ? $data['language'] : null;
            }

            if (array_key_exists('preview_start_sec', $data)) {
                $track->preview_start_sec = min(65535, max(0, (int) $data['preview_start_sec']));
            }

            if (array_key_exists('lyrics', $data)) {
                $value = trim(str_replace("\r\n", "\n", (string) $data['lyrics']));
                $track->lyrics = $value === '' ? null : mb_substr($value, 0, 20000);
            }

            if (array_key_exists('isrc', $data) && ($error = $this->applyIsrc($track, $data['isrc'])) !== null) {
                $errors['isrc'] = $error;
            }

            $track->save();

            if (array_key_exists('featuring', $data)) {
                $credits = ArtistCredits::resolve($user, [], $this->featuringEntries((array) $data['featuring']));
                $errors += $credits->errors;
                $track->artists()->delete();
                $track->artists()->createMany($credits->featuringRows());
            }

            foreach (self::CREDIT_FIELDS as $field => $role) {
                if (! array_key_exists($field, $data)) {
                    continue;
                }

                $names = collect(array_slice(array_filter((array) $data[$field], 'is_string'), 0, self::MAX_CREDITS))
                    ->map(fn (string $name): ?string => $this->clean($name, 150))
                    ->filter()->unique()->values();
                $track->credits()->where('role', $role->value)->delete();
                $track->credits()->createMany($names->map(fn (string $name, int $i): array => ['role' => $role->value, 'name' => $name, 'position' => $i])->all());
            }

            if (array_key_exists('position', $data)) {
                $this->move($track, (int) $data['position']);
            }
        });

        return $errors;
    }

    public function deleteTrack(Track $track): void
    {
        $track->load(['audio', 'release']);
        $audio = $track->audio;
        $release = $track->release;

        DB::transaction(function () use ($track, $release): void {
            UploadSession::query()->where('track_id', $track->id)->where('status', UploadStatus::Uploading)->get()
                ->each(fn (UploadSession $session) => app(ChunkedUploads::class)->cancel($session));
            $track->delete();
            $this->renumber($release);
        });

        if ($audio && ! Track::query()->where('audio_file_id', $audio->id)->exists()) {
            $audio->deleteWithFile();
        }
    }

    private function applyIsrc(Track $track, mixed $value): ?string
    {
        // Hova Music'in atadığı kod değiştirilemez.
        if ($track->isrc_source === IsrcSource::Hova) {
            return null;
        }

        $raw = trim((string) $value);

        if ($raw === '') {
            $track->forceFill(['isrc' => null, 'isrc_source' => null, 'has_own_isrc' => false]);

            return null;
        }

        $isrc = Isrc::normalize($raw);

        if ($isrc === null) {
            return __('release.validation.isrc_format');
        }

        if ($this->isrc->isReserved($isrc)) {
            return __('isrc.reserved', ['prefix' => $this->isrc->registrant()]);
        }

        $track->forceFill(['isrc' => $isrc, 'isrc_source' => IsrcSource::User, 'has_own_isrc' => true]);

        return null;
    }

    private function move(Track $track, int $position): void
    {
        $tracks = $track->release->tracks()->orderBy('position')->get()->reject(fn (Track $t): bool => $t->id === $track->id)->values();
        $tracks->splice(max(0, min($tracks->count(), $position - 1)), 0, [$track]);

        foreach ($tracks as $i => $item) {
            if ($item->position !== $i + 1) {
                $item->forceFill(['position' => $i + 1])->save();
            }
        }
    }

    private function renumber(Release $release): void
    {
        foreach ($release->tracks()->orderBy('position')->get() as $i => $track) {
            if ($track->position !== $i + 1) {
                $track->forceFill(['position' => $i + 1])->save();
            }
        }
    }

    /**
     * API biçimi: {"artist": "<ulid>"} profil, {"name": "...", "spotify": "...", "apple": "..."} konuk.
     *
     * @param  array<mixed>  $entries
     * @return list<array<string, mixed>>
     */
    private function featuringEntries(array $entries): array
    {
        return collect($entries)->filter(fn (mixed $entry): bool => is_array($entry))->map(fn (array $entry): array => isset($entry['artist'])
            ? ['kind' => ArtistCredits::KIND_PROFILE, 'artist' => (string) $entry['artist']]
            : ['kind' => ArtistCredits::KIND_GUEST, 'name' => (string) ($entry['name'] ?? ''), 'spotify' => (string) ($entry['spotify'] ?? ''), 'apple' => (string) ($entry['apple'] ?? '')]
        )->values()->all();
    }

    private function clean(mixed $value, int $max): ?string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private function date(mixed $value): ?Carbon
    {
        $value = (string) $value;

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = Carbon::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value && $date->year >= 1900 && $date->year <= 2100 ? $date : null;
    }
}
