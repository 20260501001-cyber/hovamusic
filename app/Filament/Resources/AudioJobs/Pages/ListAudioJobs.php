<?php

namespace App\Filament\Resources\AudioJobs\Pages;

use App\Filament\Resources\AudioJobs\AudioJobResource;
use Filament\Resources\Pages\ListRecords;

class ListAudioJobs extends ListRecords
{
    protected static string $resource = AudioJobResource::class;
}
