<?php

namespace App\Console\Commands;

use App\Domain\Releases\SpotifyReleaseTracker;
use App\Domain\Spotify\SpotifyCatalog;
use App\Domain\Spotify\SpotifyUnavailable;
use App\Enums\ReleaseStatus;
use App\Models\Release;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class TrackSpotifyReleases extends Command
{
    protected $signature = 'hova:spotify-track {--force : Bekleme süresine bakmadan eksik bağlantılı bütün yayınları ara}';

    protected $description = 'Gönderilmiş ve yayındaki yayınları Spotify\'da UPC ve ISRC ile arar; kesin eşleşmelerin bağlantısını otomatik yazar, diğerlerini admin\'e öneri olarak ekler.';

    /** Spotify istek sınırına takılmamak için bir çalışmada en fazla bu kadar yayın aranır. */
    private const PER_RUN = 150;

    /** Son aramanın zamanı (admin sayfasında gösterilir). */
    public const LAST_RUN_KEY = 'spotify-track:last-run';

    public function handle(SpotifyCatalog $catalog, SpotifyReleaseTracker $tracker): int
    {
        if (! $catalog->isAvailable()) {
            $this->components->warn('Spotify bağlantısı yapılandırılmadı; yayın takibi atlandı.');

            return self::SUCCESS;
        }

        $lock = Cache::lock('spotify-track:running', 900);

        if (! $lock->get()) {
            $this->components->warn('Spotify araması zaten çalışıyor.');

            return self::SUCCESS;
        }

        try {
            return $this->search($tracker);
        } finally {
            $lock->release();
        }
    }

    private function search(SpotifyReleaseTracker $tracker): int
    {
        $checked = 0;
        $suggestions = 0;
        $failed = 0;
        $accepted = 0;

        $this->candidates()
            ->with('tracks')
            ->limit(self::PER_RUN)
            ->get()
            ->each(function (Release $release) use ($tracker, &$checked, &$suggestions, &$failed, &$accepted): void {
                $wasLinked = $release->spotify_album_id !== null;

                try {
                    $suggestions += $tracker->check($release);
                    $checked++;
                    $accepted += (int) (! $wasLinked && $release->fresh()?->spotify_album_id !== null);
                } catch (SpotifyUnavailable $e) {
                    $failed++;
                    Log::warning('Spotify yayın takibi yapılamadı.', ['release' => $release->ulid, 'error' => $e->getMessage()]);
                }
            });

        Cache::forever(self::LAST_RUN_KEY, ['at' => now()->toIso8601String(), 'checked' => $checked, 'accepted' => $accepted, 'suggestions' => $suggestions, 'failed' => $failed]);
        $this->components->info("Kontrol edilen yayın: {$checked}, otomatik bağlanan: {$accepted}, yeni öneri: {$suggestions}, hata: {$failed}");

        return self::SUCCESS;
    }

    /**
     * Gönderilmiş ya da yayındaki, Spotify bağlantısı veya parça kimliği eksik yayınlar.
     * Yeni (son 60 gün) ya da çıkışı yaklaşan yayınlar saatte bir, eskiler günde bir aranır;
     * --force ile bekleme süresine bakılmaz (en uzun süredir aranmayanlar önce).
     *
     * @return Builder<Release>
     */
    private function candidates(): Builder
    {
        return Release::query()
            ->whereIn('status', [ReleaseStatus::Delivered, ReleaseStatus::Live])
            ->where(fn (Builder $query) => $query
                ->whereNull('spotify_album_id')
                ->orWhereHas('tracks', fn (Builder $tracks) => $tracks->whereNotNull('isrc')->whereNull('spotify_track_id')))
            ->when(! $this->option('force'), fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereNull('spotify_checked_at')
                ->orWhere(fn (Builder $recent) => $recent
                    ->where(fn (Builder $date) => $date->whereNull('release_date')->orWhereDate('release_date', '>=', today()->subDays(60)))
                    ->where('spotify_checked_at', '<=', now()->subMinutes(50)))
                ->orWhere('spotify_checked_at', '<=', now()->subHours(23))))
            ->orderBy('spotify_checked_at');
    }
}
