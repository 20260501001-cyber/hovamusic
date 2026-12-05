<?php

namespace App\Console\Commands;

use App\Domain\Playlists\LabelPlaylists;
use App\Domain\Spotify\SpotifyAccount;
use App\Domain\Spotify\SpotifyUnavailable;
use App\Models\LabelPlaylist;
use Illuminate\Console\Command;

class SyncLabelPlaylists extends Command
{
    protected $signature = 'hova:label-playlists';

    protected $description = 'Hova playlist\'lerini Spotify\'da en yeni yayınlarla günceller ve kapaklarını yeniler.';

    public function handle(SpotifyAccount $spotify, LabelPlaylists $playlists): int
    {
        if (! $spotify->isConnected()) {
            $this->line('Spotify hesabı bağlı değil.');

            return self::SUCCESS;
        }

        LabelPlaylist::query()->where('is_active', true)->orderBy('id')->each(function (LabelPlaylist $playlist) use ($playlists): void {
            try {
                $changed = $playlists->sync($playlist);
                $this->line($playlist->name.': '.($changed ? 'güncellendi' : 'değişiklik yok'));
            } catch (SpotifyUnavailable $e) {
                $playlist->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 300)])->save();
                $this->warn($playlist->name.': '.$e->getMessage());
            }
        });

        return self::SUCCESS;
    }
}
