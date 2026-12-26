<?php

namespace App\Domain\Releases;

use App\Domain\Api\ReleaseEditor;
use App\Domain\Isrc\IsrcAllocator;
use App\Domain\Isrc\IsrcExhausted;
use App\Domain\Media\CoverProcessor;
use App\Domain\Media\CoverRejected;
use App\Enums\ReleaseStatus;
use App\Models\Admin;
use App\Models\Artist;
use App\Models\Release;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Admin'in kullanıcı adına yayın hazırlaması. Yayın kullanıcının olur; admin hazırlarken
 * kullanıcı değiştiremez. Hazır olunca inceleme atlanıp doğrudan "Onaylandı" yapılır;
 * plan ve aylık yayın limitine bakılmaz, limite de sayılmaz. Kullanıcı adına hak beyanı
 * kaydedilmez; onayı veren admin denetim kaydına yazılır.
 */
class AdminReleaseUploads
{
    public function __construct(
        private readonly ReleaseEditor $editor,
        private readonly CoverProcessor $covers,
        private readonly ReleaseValidator $validator,
        private readonly ReleaseWorkflow $workflow,
        private readonly IsrcAllocator $isrc,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Taslak açar. Sanatçı kullanıcının profillerinden seçilir ya da yeni adla oluşturulur.
     */
    public function start(User $owner, Admin $admin, string $title, ?string $type, ?string $artistUlid, ?string $newArtist): Release
    {
        return DB::transaction(function () use ($owner, $admin, $title, $type, $artistUlid, $newArtist): Release {
            $artist = $artistUlid !== null ? $owner->artists()->where('ulid', $artistUlid)->first() : null;

            if ($artist === null && filled($newArtist)) {
                $artist = new Artist(['name' => trim((string) $newArtist), 'create_new_spotify' => true, 'create_new_apple' => true]);
                $artist->user()->associate($owner);
                $artist->save();
            }

            $release = $this->editor->create($owner);
            $release->forceFill(['uploaded_by_admin_id' => $admin->id])->save();
            $this->editor->updateRelease($release, $owner, array_filter([
                'title' => $title,
                'type' => $type,
                'primary_artists' => $artist !== null ? [$artist->ulid] : null,
            ], fn (mixed $value): bool => $value !== null));

            $this->audit->record('release.admin_upload_started', $release, ['user' => $owner->ulid], $admin);

            return $release->refresh();
        });
    }

    /**
     * @throws CoverRejected
     */
    public function setCover(Release $release, string $path, string $originalName): void
    {
        $media = $this->covers->store($release->user, $path, $originalName);
        $previous = $release->cover;
        $release->forceFill(['cover_media_id' => $media->id])->save();

        if ($previous && ! Release::withTrashed()->where('cover_media_id', $previous->id)->exists()) {
            $previous->deleteWithFile();
        }
    }

    /**
     * Onay öncesi eksikler (adım adım düz liste).
     *
     * @return list<string>
     */
    public function issues(Release $release): array
    {
        $release->unsetRelations();

        return array_values(array_merge(...array_values($this->validator->validate($release)) ?: [[]]));
    }

    /**
     * Eksik yoksa eksik ISRC'leri atar ve yayını "Onaylandı" yapar.
     *
     * @return list<string> Eksikler; boşsa onaylandı.
     */
    public function approve(Release $release, Admin $admin): array
    {
        if (! $release->isAdminDraft()) {
            return [__('release.validation.not_submittable')];
        }

        $issues = $this->issues($release);

        if ($issues !== []) {
            return $issues;
        }

        try {
            DB::transaction(function () use ($release, $admin): void {
                $this->isrc->assignMissing($release, $admin);
                $release->forceFill(['first_submitted_at' => $release->first_submitted_at ?? now()])->save();
                $this->workflow->transition($release, ReleaseStatus::Approved, $admin);
                $this->audit->record('release.admin_upload_approved', $release, [], $admin);
            });
        } catch (IsrcExhausted $exhausted) {
            return [$exhausted->getMessage()];
        }

        return [];
    }
}
