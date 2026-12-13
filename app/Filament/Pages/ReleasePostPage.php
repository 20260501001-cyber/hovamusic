<?php

namespace App\Filament\Pages;

use App\Domain\Promo\ReleasePost;
use App\Models\Admin;
use App\Models\Release;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Yayın seçilir, kapağı, adı ve sanatçısıyla Instagram'a hazır "OUT NOW" görseli üretilir.
 *
 * @property-read Schema $form
 */
class ReleasePostPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-image';

    protected static string|UnitEnum|null $navigationGroup = 'İnceleme';

    protected static ?string $navigationLabel = 'Paylaşım görseli';

    protected static ?string $title = 'Paylaşım görseli';

    protected static ?string $slug = 'paylasim-gorseli';

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.release-post';

    public const FORMAT_LABELS = [
        'square' => 'Kare gönderi (1080×1080)',
        'portrait' => 'Dikey gönderi (1080×1350)',
        'story' => 'Hikâye / Reels (1080×1920)',
    ];

    #[Url(as: 'yayin')]
    public ?string $release = null;

    #[Url(as: 'bicim')]
    public string $format = 'square';

    public static function canAccess(): bool
    {
        $admin = auth('admin')->user();

        return $admin instanceof Admin && $admin->isReviewer();
    }

    public function mount(): void
    {
        $this->form->fill(['release' => $this->release, 'format' => $this->format]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('release')
                ->label('Yayın')
                ->placeholder('Yayın adı, sanatçı ya da UPC ile ara')
                ->searchable()
                ->getSearchResultsUsing(fn (string $search): array => Release::query()
                    ->with('artists')
                    ->where(fn ($query) => $query->where('title', 'like', '%'.$search.'%')->orWhere('upc', $search)
                        ->orWhereHas('artists', fn ($artists) => $artists->where('name', 'like', '%'.$search.'%')))
                    ->latest('id')->limit(30)->get()
                    ->mapWithKeys(fn (Release $release): array => [$release->ulid => self::label($release)])->all())
                ->getOptionLabelUsing(fn (?string $value): ?string => ($release = Release::query()->with('artists')->firstWhere('ulid', $value)) ? self::label($release) : null)
                ->live(),
            Select::make('format')
                ->label('Biçim')
                ->options(self::FORMAT_LABELS)
                ->selectablePlaceholder(false)
                ->live(),
        ])->columns(2);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $release = $this->release !== null ? Release::query()->with(['artists', 'cover'])->firstWhere('ulid', $this->release) : null;
        $format = array_key_exists($this->format, ReleasePost::FORMATS) ? $this->format : 'square';

        return [
            'selected' => $release,
            'hasCover' => $release?->cover?->isValid() ?? false,
            'imageUrl' => $release !== null ? route('admin.release-post', ['release' => $release->ulid, 'format' => $format]) : null,
            'downloadUrl' => $release !== null ? route('admin.release-post', ['release' => $release->ulid, 'format' => $format, 'indir' => 1]) : null,
        ];
    }

    private static function label(Release $release): string
    {
        return $release->title.' — '.$release->artistLine();
    }
}
