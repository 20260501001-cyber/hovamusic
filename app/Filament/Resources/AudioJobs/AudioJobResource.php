<?php

namespace App\Filament\Resources\AudioJobs;

use App\Enums\AudioJobKind;
use App\Enums\AudioJobStatus;
use App\Filament\Resources\AudioJobs\Pages\ListAudioJobs;
use App\Models\AudioJob;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Stüdyo işleri. Ödenip başarısız olan işler iade için Polar'dan elle kontrol edilir.
 */
class AudioJobResource extends Resource
{
    protected static ?string $model = AudioJob::class;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-sliders-horizontal';

    protected static string|UnitEnum|null $navigationGroup = 'Finans';

    protected static ?string $modelLabel = 'Stüdyo işi';

    protected static ?string $pluralModelLabel = 'Stüdyo işleri';

    protected static ?string $slug = 'studyo-isleri';

    protected static ?int $navigationSort = 60;

    public static function table(Table $table): Table
    {
        $tz = config('hova.display_timezone');

        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['user', 'track', 'order']))
            ->columns([
                TextColumn::make('created_at')->label('Oluşturma')->dateTime('d.m.Y H:i')->timezone($tz)->sortable(),
                TextColumn::make('user.email')->label('Kullanıcı')->searchable(),
                TextColumn::make('kind')->label('Hizmet')->formatStateUsing(fn (AudioJobKind $state): string => $state->label()),
                TextColumn::make('track.title')->label('Parça')->placeholder('—'),
                TextColumn::make('status')->label('Durum')->badge()
                    ->formatStateUsing(fn (AudioJobStatus $state): string => $state->label())
                    ->color(fn (AudioJobStatus $state): string => match ($state) {
                        AudioJobStatus::Done => 'success',
                        AudioJobStatus::Failed => 'danger',
                        AudioJobStatus::PreviewReady => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('paid_at')->label('Ödeme')->dateTime('d.m.Y H:i')->timezone($tz)->placeholder('—'),
                TextColumn::make('order.provider_id')->label('Polar sipariş')->fontFamily('mono')->limit(14)->copyable()->placeholder('—'),
                TextColumn::make('error')->label('Hata')->limit(80)->wrap()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('kind')->label('Hizmet')
                    ->options(collect(AudioJobKind::cases())->mapWithKeys(fn (AudioJobKind $kind): array => [$kind->value => $kind->label()])->all()),
                SelectFilter::make('status')->label('Durum')
                    ->options(collect(AudioJobStatus::cases())->mapWithKeys(fn (AudioJobStatus $status): array => [$status->value => $status->label()])->all()),
                Filter::make('paid_failed')->label('Ödenmiş ve başarısız')
                    ->query(fn ($query) => $query->whereNotNull('paid_at')->where('status', AudioJobStatus::Failed)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAudioJobs::route('/'),
        ];
    }
}
