<?php

namespace App\Console\Commands;

use App\Enums\ReleaseStatus;
use App\Models\Release;
use App\Notifications\SpotifyPitchReminder;
use Illuminate\Console\Command;

class SendPitchReminders extends Command
{
    /** Spotify, yayından en az bu kadar gün önce yapılan öneriyi Release Radar'a ekler. */
    public const MIN_DAYS = 7;

    /** Bundan daha erken hatırlatılmaz; yayın Spotify for Artists'te görünmemiş olabilir. */
    public const MAX_DAYS = 28;

    protected $signature = 'hova:pitch-reminders';

    protected $description = 'Onaylanan yayınlar için yayın tarihine en az 7 gün kala Spotify pitch hatırlatması gönderir.';

    public function handle(): int
    {
        $today = now(config('hova.display_timezone'))->startOfDay();
        $count = 0;

        Release::query()
            ->whereIn('status', [ReleaseStatus::Approved, ReleaseStatus::Delivered])
            ->whereNull('pitch_reminded_at')
            ->whereBetween('release_date', [$today->copy()->addDays(self::MIN_DAYS)->toDateString(), $today->copy()->addDays(self::MAX_DAYS)->toDateString()])
            ->with('user')
            ->each(function (Release $release) use (&$count): void {
                $release->user?->notify(new SpotifyPitchReminder($release));
                $release->forceFill(['pitch_reminded_at' => now()])->save();
                $count++;
            });

        $this->components->info("Gönderilen hatırlatma: {$count}");

        return self::SUCCESS;
    }
}
