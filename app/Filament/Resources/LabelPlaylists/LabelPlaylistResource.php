<?php

namespace App\Filament\Resources\LabelPlaylists;

use App\Domain\Playlists\LabelPlaylists;
use App\Domain\Spotify\SpotifyUnavailable;
use App\Filament\Resources\LabelPlaylists\Pages\ManageLabelPlaylists;
use App\Models\Genre;
use App\Models\LabelPlaylist;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Hova'nın Spotify hesabındaki otomatik playlist'ler.
 */
class LabelPlaylistResource extends Resource
{
    protected static ?string $model = LabelPlaylist::class;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-list-music';

    protected static string|UnitEnum|null $navigationGroup = 'Spotify';

    protected static ?string $modelLabel = 'Playlist';

    protected static ?string $pluralModelLabel = 'Hova playlist\'leri';

    protected static ?string $slug = 'hova-playlistleri';

    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Ad')->required()->maxLength(100)->placeholder('Hova Yeni Çıkanlar')->columnSpanFull(),
            Textarea::make('description')->label('Açıklama')->maxLength(300)->rows(2)->columnSpanFull()
                ->helperText('Boş bırakılırsa varsayılan açıklama kullanılır.'),
            Select::make('genre_id')->label('Tür')->placeholder('Tüm türler')
                ->options(fn (): array => Genre::query()->whereNull('parent_id')->orderBy('sort')->pluck('name', 'id')->all())
                ->helperText('Seçilirse o tür ve alt türlerindeki yayınlar eklenir.'),
            TextInput::make('max_tracks')->label('En fazla parça')->numeric()->minValue(5)->maxValue(100)->default(50)->required(),
            TextInput::make('max_per_artist')->label('Sanatçı başına en fazla parça')->numeric()->minValue(1)->maxValue(10)->default(2)->required(),
            Toggle::make('auto_cover')->label('Otomatik kapak')->default(true)->inline(false)
                ->helperText('Baştaki 4 yayının kapağından kolaj; liste değişince yenilenir.'),
            Toggle::make('is_active')->label('Otomatik güncelle')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->columns([
                TextColumn::make('name')->label('Ad')->searchable()
                    ->url(fn (LabelPlaylist $record): ?string => $record->spotifyUrl(), shouldOpenInNewTab: true),
                TextColumn::make('genre.name')->label('Tür')->placeholder('Tümü'),
                TextColumn::make('track_count')->label('Parça'),
                TextColumn::make('synced_at')->label('Son güncelleme')->since()->placeholder('—'),
                TextColumn::make('last_error')->label('Hata')->limit(60)->placeholder('—')->color('danger'),
                ToggleColumn::make('is_active')->label('Otomatik'),
            ])
            ->recordActions([
                Action::make('sync')->label('Şimdi güncelle')->icon('lucide-refresh-cw')
                    ->action(function (LabelPlaylist $record, LabelPlaylists $playlists): void {
                        try {
                            $playlists->publish($record);
                            $playlists->sync($record);
                            Notification::make()->success()->title($record->track_count.' parçayla güncellendi.')->send();
                        } catch (SpotifyUnavailable $e) {
                            $record->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 300)])->save();
                            Notification::make()->danger()->title($e->getMessage())->send();
                        }
                    }),
                EditAction::make(),
                DeleteAction::make()->modalDescription('Playlist Hova\'dan silinir; Spotify\'daki playlist kalır, istersen Spotify\'dan elle silebilirsin.'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLabelPlaylists::route('/')];
    }
}
