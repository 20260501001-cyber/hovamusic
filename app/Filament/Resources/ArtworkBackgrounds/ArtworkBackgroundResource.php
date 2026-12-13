<?php

namespace App\Filament\Resources\ArtworkBackgrounds;

use App\Filament\Resources\ArtworkBackgrounds\Pages\ManageArtworkBackgrounds;
use App\Models\ArtworkBackground;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;
use UnitEnum;

/**
 * Kapak oluşturucunun arka plan fotoğrafları. Yüklenen fotoğraflar kullanıcıların
 * kapaklarında kullanılabilir; yalnızca kullanım hakkı olan fotoğraflar eklenmeli.
 */
class ArtworkBackgroundResource extends Resource
{
    protected static ?string $model = ArtworkBackground::class;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-images';

    protected static string|UnitEnum|null $navigationGroup = 'İnceleme';

    protected static ?string $modelLabel = 'Kapak arka planı';

    protected static ?string $pluralModelLabel = 'Kapak arka planları';

    protected static ?string $slug = 'kapak-arka-planlari';

    protected static ?int $navigationSort = 41;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Ad')->required()->maxLength(80)->placeholder('Gece yağmuru'),
            TextInput::make('sort')->label('Sıra')->numeric()->minValue(0)->maxValue(999)->default(0),
            FileUpload::make('path')->label('Fotoğraf')->required()->columnSpanFull()
                ->image()->disk(ArtworkBackground::DISK)->directory('artwork-backgrounds')->visibility('private')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(20480)
                ->rules(['dimensions:min_width=2000,min_height=2000'])
                ->helperText('En az 2000×2000 px, kare olması iyi olur (değilse ortadan kırpılır). Yalnızca ticari kullanım hakkın olan fotoğrafları yükle; kullanıcılar bunları yayın kapağında kullanacak.'),
            Toggle::make('is_active')->label('Kullanıcılara göster')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->label('Ad')->searchable(),
                TextColumn::make('sort')->label('Sıra')->sortable(),
                TextColumn::make('created_at')->label('Eklenme')->since(),
                ToggleColumn::make('is_active')->label('Görünür'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->after(fn (ArtworkBackground $record) => Storage::disk(ArtworkBackground::DISK)->delete($record->path)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageArtworkBackgrounds::route('/')];
    }
}
