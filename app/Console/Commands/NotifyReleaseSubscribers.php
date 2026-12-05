<?php

namespace App\Console\Commands;

use App\Enums\ReleaseStatus;
use App\Models\Release;
use App\Models\ReleaseSubscriber;
use App\Notifications\ReleaseNowLive;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class NotifyReleaseSubscribers extends Command
{
    protected $signature = 'hova:release-notify';

    protected $description = 'Yayına giren yayınlar için "haber ver" diyen dinleyicilere e-posta gönderir ve kayıtlarını siler.';

    public function handle(): int
    {
        $sent = 0;

        Release::query()
            ->where('status', ReleaseStatus::Live)
            ->whereHas('subscribers')
            ->orderBy('id')
            ->each(function (Release $release) use (&$sent): void {
                $release->subscribers()->orderBy('id')->chunkById(200, function ($subscribers) use ($release, &$sent): void {
                    foreach ($subscribers as $subscriber) {
                        Notification::route('mail', $subscriber->email)->notify(new ReleaseNowLive($release));
                        $subscriber->delete();
                        $sent++;
                    }
                });
            });

        // Yayına girmeyecek (reddedilen, kaldırılan) yayınların kayıtları ve bir yıldan eski kayıtlar tutulmaz.
        $purged = ReleaseSubscriber::query()
            ->where(fn ($query) => $query
                ->whereHas('release', fn ($release) => $release->whereIn('status', [ReleaseStatus::Rejected, ReleaseStatus::TakedownRequested, ReleaseStatus::TakenDown]))
                ->orWhereDoesntHave('release')
                ->orWhere('created_at', '<', now()->subYear()))
            ->delete();

        $this->components->info("Gönderilen bildirim: {$sent}, silinen eski kayıt: {$purged}");

        return self::SUCCESS;
    }
}
