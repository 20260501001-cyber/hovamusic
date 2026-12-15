<?php

namespace App\Filament\Resources\SpotifyMatches\Pages;

use App\Console\Commands\TrackSpotifyReleases;
use App\Domain\Spotify\SpotifyCatalog;
use App\Filament\Resources\SpotifyMatches\SpotifyMatchResource;
use App\Models\Admin;
use App\Support\Audit\AuditLogger;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

class ManageSpotifyMatches extends ManageRecords
{
    protected static string $resource = SpotifyMatchResource::class;

    /** Elle aramalar arasında beklenen süre (saniye). */
    private const COOLDOWN = 300;

    public function getSubheading(): ?string
    {
        $last = Cache::get(TrackSpotifyReleases::LAST_RUN_KEY);

        if (! is_array($last)) {
            return 'Arama saatte bir kendiliğinden çalışır.';
        }

        return sprintf(
            'Son arama %s: %d yayın kontrol edildi, %d yayın Spotify\'a bağlandı, %d yeni öneri. Arama saatte bir kendiliğinden çalışır.',
            Carbon::parse($last['at'])->locale('tr')->diffForHumans(),
            $last['checked'] ?? 0,
            $last['accepted'] ?? 0,
            $last['suggestions'] ?? 0,
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('searchNow')
                ->label('Şimdi ara')
                ->icon('lucide-search')
                ->visible(fn (): bool => auth('admin')->user() instanceof Admin && auth('admin')->user()->isReviewer())
                ->requiresConfirmation()
                ->modalHeading('Spotify araması başlatılsın mı?')
                ->modalDescription('Gönderilmiş ve yayındaki, Spotify bağlantısı eksik bütün yayınlar bekleme süresine bakılmadan aranır (bir seferde en fazla 150). Kesin eşleşmeler otomatik bağlanır, diğerleri bu listeye öneri olarak düşer. Birkaç dakika sürebilir.')
                ->modalSubmitActionLabel('Aramayı başlat')
                ->action(function (): void {
                    if (! app(SpotifyCatalog::class)->isAvailable()) {
                        Notification::make()->danger()->title('Spotify bağlantısı yapılandırılmamış.')->send();

                        return;
                    }

                    if (! Cache::add('spotify-track:manual', true, self::COOLDOWN)) {
                        Notification::make()->warning()->title('Arama az önce başlatıldı.')->body('Birkaç dakika sonra tekrar deneyebilirsin.')->send();

                        return;
                    }

                    Artisan::queue('hova:spotify-track', ['--force' => true])->onQueue('default');
                    app(AuditLogger::class)->record('spotify.search_started', null, []);
                    Notification::make()->success()->title('Spotify araması başladı.')->body('Sonuçlar birkaç dakika içinde bu listede görünür; sayfayı yenile.')->send();
                }),
        ];
    }
}
