<?php

namespace App\Filament\Resources\LabelPlaylists\Pages;

use App\Domain\Playlists\LabelPlaylists;
use App\Domain\Spotify\SpotifyAccount;
use App\Domain\Spotify\SpotifyUnavailable;
use App\Filament\Resources\LabelPlaylists\LabelPlaylistResource;
use App\Models\LabelPlaylist;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageLabelPlaylists extends ManageRecords
{
    protected static string $resource = LabelPlaylistResource::class;

    public function getSubheading(): ?string
    {
        return app(SpotifyAccount::class)->isConnected()
            ? 'Playlist\'ler 6 saatte bir en yeni yayınlarla güncellenir. Yalnızca "Yayında" olan ve Spotify bağlantısı onaylanmış parçalar eklenir.'
            : 'Önce Spotify → Spotify hesabı sayfasından Hova\'nın Spotify hesabını bağla.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Playlist ekle')
                ->visible(app(SpotifyAccount::class)->isConnected())
                ->after(function (LabelPlaylist $record, LabelPlaylists $playlists): void {
                    try {
                        $playlists->sync($record);
                        Notification::make()->success()->title('Playlist Spotify\'da oluşturuldu.')->send();
                    } catch (SpotifyUnavailable $e) {
                        $record->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 300)])->save();
                        Notification::make()->danger()->title('Spotify\'a gönderilemedi: '.$e->getMessage())->send();
                    }
                }),
        ];
    }
}
