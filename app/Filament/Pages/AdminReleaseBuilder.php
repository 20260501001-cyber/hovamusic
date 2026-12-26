<?php

namespace App\Filament\Pages;

use App\Domain\Api\ReleaseEditor;
use App\Domain\Media\CoverRejected;
use App\Domain\Releases\AdminReleaseUploads;
use App\Enums\AccountType;
use App\Enums\CreditRole;
use App\Enums\IsrcSource;
use App\Enums\MediaStatus;
use App\Enums\ReleaseType;
use App\Filament\Resources\Releases\ReleaseResource;
use App\Models\Admin;
use App\Models\Genre;
use App\Models\Release;
use App\Models\Track;
use App\Support\Format;
use App\Support\Locale\Languages;
use App\Support\Settings;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Url;

/**
 * Admin'in kullanıcı adına yayın hazırladığı sayfa: bilgiler ve kapak (form), parçalar
 * ve parça parça ses yükleme, sonunda kontrol edip doğrudan "Onaylandı".
 * Kullanıcı sayfasındaki "Yayın yükle" ile açılır; menüde görünmez.
 *
 * @property-read Schema $form
 */
class AdminReleaseBuilder extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-disc-3';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'yayin-hazirla';

    protected string $view = 'filament.pages.admin-release-builder';

    #[Url(as: 'yayin')]
    public string $releaseUlid = '';

    /** @var array<string, mixed> */
    public array $info = [];

    /** @var array<string, array<string, mixed>> Parça ulid → alanlar */
    public array $tracks = [];

    /** @var list<string> */
    public array $issues = [];

    public static function canAccess(): bool
    {
        $admin = auth('admin')->user();

        return $admin instanceof Admin && $admin->isReviewer();
    }

    public function getTitle(): string
    {
        $release = $this->release();

        return 'Kullanıcı adına yayın: '.($release->title ?: 'Yeni yayın');
    }

    public function getSubheading(): ?string
    {
        $release = $this->release();

        return $release->user->name.' ('.$release->user->email.') adına. Onaylayınca inceleme atlanır, yayın "Onaylandı" olur; plan limiti uygulanmaz.';
    }

    public function mount(): void
    {
        $release = $this->release();

        if (! $release->isAdminDraft()) {
            $this->redirect(ReleaseResource::getUrl('view', ['record' => $release->ulid]));

            return;
        }

        $this->fillFromRelease();
    }

    public function form(Schema $schema): Schema
    {
        $owner = $this->release()->user;

        return $schema->statePath('info')->columns(2)->components([
            TextInput::make('title')->label('Yayın adı')->maxLength(200)->required(),
            TextInput::make('version')->label('Versiyon')->maxLength(120)->placeholder('Remix, Akustik…'),
            Select::make('type')->label('Tür')->options(collect(ReleaseType::cases())->mapWithKeys(fn (ReleaseType $type): array => [$type->value => $type->label()])->all())->required(),
            Select::make('primary_artists')->label('Ana sanatçı(lar)')->multiple()->required()
                ->options($owner->artists()->orderBy('name')->pluck('name', 'ulid')->all())
                ->helperText('Kullanıcının sanatçı profilleri. Yeni profil kullanıcı sayfasındaki "Yayın yükle" ile eklenebilir.'),
            Select::make('genre_id')->label('Tür (müzik)')->options(Genre::query()->active()->topLevel()->orderBy('name')->pluck('name', 'id')->all())->live()->required(),
            Select::make('subgenre_id')->label('Alt tür')
                ->options(fn (Get $get): array => filled($get('genre_id')) ? Genre::query()->active()->where('parent_id', $get('genre_id'))->orderBy('name')->pluck('name', 'id')->all() : []),
            Select::make('language')->label('Dil')->options(Languages::options())->searchable()->required(),
            DatePicker::make('release_date')->label('Yayın tarihi')->native(false)->required(),
            DatePicker::make('original_release_date')->label('İlk yayın tarihi')->native(false)->helperText('Daha önce yayınlandıysa.'),
            TextInput::make('upc')->label('UPC')->maxLength(13)->helperText('Boş bırakılırsa mağazaya gönderimde atanır.'),
            TextInput::make('label_name')->label('Plak şirketi')->maxLength(150)->visible($owner->account_type === AccountType::Label),
            TextInput::make('p_line')->label('℗ satırı')->maxLength(200),
            TextInput::make('c_line')->label('© satırı')->maxLength(200),
            FileUpload::make('cover')->label('Kapak')->image()->columnSpanFull()
                ->disk('local')->directory('admin-cover-uploads')->visibility('private')
                ->acceptedFileTypes(['image/jpeg', 'image/png'])->maxSize(intdiv(app(Settings::class)->coverMaxBytes(), 1024))
                ->helperText('3000×3000 px JPG ya da PNG. Kaydedince kontrol edilir; yeni dosya eskisinin yerine geçer.'),
        ]);
    }

    public function save(): void
    {
        $release = $this->release();
        abort_unless($release->isAdminDraft(), 403);
        $data = $this->form->getState();
        $owner = $release->user;
        $editor = app(ReleaseEditor::class);

        $errors = $editor->updateRelease($release, $owner, [
            'title' => $data['title'] ?? null,
            'version' => $data['version'] ?? null,
            'type' => $data['type'] ?? null,
            'genre_id' => $data['genre_id'] ?? null,
            'subgenre_id' => $data['subgenre_id'] ?? null,
            'language' => $data['language'] ?? null,
            'release_date' => $data['release_date'] ?? null,
            'original_release_date' => $data['original_release_date'] ?? null,
            'upc' => $data['upc'] ?? null,
            'p_line' => $data['p_line'] ?? null,
            'c_line' => $data['c_line'] ?? null,
            'primary_artists' => array_values((array) ($data['primary_artists'] ?? [])),
            ...($owner->account_type === AccountType::Label ? ['label_name' => $data['label_name'] ?? null] : []),
        ]);

        foreach ($release->tracks()->get() as $track) {
            $fields = $this->tracks[$track->ulid] ?? null;

            if ($fields === null) {
                continue;
            }

            $errors += collect($editor->updateTrack($track, $owner, [
                'title' => $fields['title'] ?? null,
                'version' => $fields['version'] ?? null,
                'explicit' => (bool) ($fields['explicit'] ?? false),
                'language' => $fields['language'] ?? null,
                'isrc' => $track->isrc_source === IsrcSource::Hova ? null : ($fields['isrc'] ?? ''),
                'composers' => $this->names($fields['composers'] ?? ''),
                'lyricists' => $this->names($fields['lyricists'] ?? ''),
            ]))->mapWithKeys(fn (string $message, string $field): array => ["track.{$track->ulid}.{$field}" => $track->position.'. parça: '.$message])->all();
        }

        // Yayın "açık içerik" bilgisi parçalardan gelir.
        $release->forceFill(['explicit' => $release->tracks()->where('explicit', true)->exists()])->save();

        $cover = $data['cover'] ?? null;
        $file = is_array($cover) ? reset($cover) : $cover;

        if (is_string($file) && $file !== '') {
            $disk = Storage::disk('local');

            try {
                app(AdminReleaseUploads::class)->setCover($release, $disk->path($file), basename($file));
            } catch (CoverRejected $rejected) {
                $errors['cover'] = implode(' ', $rejected->errors);
            } finally {
                $disk->delete($file);
            }
        }

        $this->fillFromRelease();

        if ($errors !== []) {
            Notification::make()->warning()->title('Bazı alanlar kaydedilemedi.')->body(implode("\n", $errors))->persistent()->send();

            return;
        }

        Notification::make()->success()->title('Kaydedildi.')->send();
    }

    public function addTrack(): void
    {
        $release = $this->release();
        abort_unless($release->isAdminDraft(), 403);
        $this->save();
        app(ReleaseEditor::class)->addTrack($release);
        $this->fillFromRelease();
    }

    public function removeTrack(string $ulid): void
    {
        $release = $this->release();
        abort_unless($release->isAdminDraft(), 403);
        $track = $release->tracks()->where('ulid', $ulid)->first();

        if ($track !== null) {
            app(ReleaseEditor::class)->deleteTrack($track);
        }

        $this->fillFromRelease();
    }

    /**
     * Ses yükleyicisi dosya tamamlanınca çağırır; kontrol sonucu yeniden yüklenir.
     */
    public function audioUploaded(string $ulid): void
    {
        $this->fillFromRelease();
    }

    public function refreshAudio(): void
    {
        $this->fillFromRelease();
    }

    public function approve(): void
    {
        $this->save();
        $release = $this->release();
        $admin = auth('admin')->user();
        abort_unless($admin instanceof Admin, 403);

        $issues = app(AdminReleaseUploads::class)->approve($release, $admin);

        if ($issues !== []) {
            $this->issues = $issues;
            Notification::make()->danger()->title('Onaylanmadı: eksikler var.')->body('Sayfanın altındaki listeye bak.')->send();

            return;
        }

        Notification::make()->success()->title('Yayın onaylandı.')->body('Kullanıcıya bildirim gitti. Mağazalara gönderimi yayın sayfasından yapabilirsin.')->send();
        $this->redirect(ReleaseResource::getUrl('view', ['record' => $release->ulid]));
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $release = $this->release()->load(['tracks.audio', 'tracks.credits', 'cover']);
        $settings = app(Settings::class);

        return [
            'record' => $release,
            'trackModels' => $release->tracks->sortBy('position')->values(),
            'hasCover' => $release->cover?->isValid() ?? false,
            'languages' => Languages::options(),
            'audioMax' => $settings->audioMaxBytes(),
            'audioMaxText' => Format::bytes($settings->audioMaxBytes()),
            'validStatus' => MediaStatus::Valid,
            'uploadMessages' => [
                'extension' => __('media.audio.extension'),
                'no_extension' => __('media.no_extension'),
                'empty' => __('media.audio.empty'),
                'too_large' => __('media.audio.too_large'),
                'not_audio' => __('media.audio.not_audio'),
                'failed' => __('media.upload.failed'),
                'uploading_meta' => __('release.tracks.audio.uploading_meta'),
            ],
        ];
    }

    private function release(): Release
    {
        $release = Release::query()->with('user')->where('ulid', $this->releaseUlid)->first();
        abort_if($release === null || $release->uploaded_by_admin_id === null, 404);

        return $release;
    }

    private function fillFromRelease(): void
    {
        $release = $this->release()->load(['artists.artist', 'tracks.credits']);

        $this->form->fill([
            'title' => $release->title,
            'version' => $release->version,
            'type' => $release->type?->value,
            'primary_artists' => $release->artists->where('role', 'primary')->map(fn ($credit) => $credit->artist?->ulid)->filter()->values()->all(),
            'genre_id' => $release->genre_id,
            'subgenre_id' => $release->subgenre_id,
            'language' => $release->language,
            'release_date' => $release->release_date?->format('Y-m-d'),
            'original_release_date' => $release->original_release_date?->format('Y-m-d'),
            'upc' => $release->upc,
            'label_name' => $release->label_name,
            'p_line' => $release->p_line,
            'c_line' => $release->c_line,
            'cover' => null,
        ]);

        $this->tracks = $release->tracks->sortBy('position')->mapWithKeys(fn (Track $track): array => [$track->ulid => [
            'title' => $track->title,
            'version' => $track->version,
            'explicit' => (bool) $track->explicit,
            'language' => $track->language ?? $release->language,
            'isrc' => $track->isrc,
            'composers' => implode(', ', $track->creditNames(CreditRole::Composer)),
            'lyricists' => implode(', ', $track->creditNames(CreditRole::Lyricist)),
        ]])->all();
    }

    /**
     * @return list<string>
     */
    private function names(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $value)), fn (string $name): bool => $name !== ''));
    }
}
