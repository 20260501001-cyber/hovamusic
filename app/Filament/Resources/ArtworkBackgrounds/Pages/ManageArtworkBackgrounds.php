<?php

namespace App\Filament\Resources\ArtworkBackgrounds\Pages;

use App\Filament\Resources\ArtworkBackgrounds\ArtworkBackgroundResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageArtworkBackgrounds extends ManageRecords
{
    protected static string $resource = ArtworkBackgroundResource::class;

    public function getSubheading(): ?string
    {
        return 'Burada eklenen fotoğraflar kullanıcı panelindeki kapak oluşturucuda, hazır arka planların yanında görünür.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Arka plan ekle')];
    }
}
