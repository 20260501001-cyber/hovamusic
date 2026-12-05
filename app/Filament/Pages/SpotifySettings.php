<?php

namespace App\Filament\Pages;

use App\Domain\Spotify\SpotifyAccount;
use App\Models\Admin;
use App\Support\Audit\AuditLogger;
use App\Support\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use UnitEnum;

/**
 * Hova'nın Spotify hesabı bağlantısı (playlist yönetimi, "şimdi çalan") ve ilgili
 * site ayarları. Bağlantı yalnızca Süper Admin tarafından kurulur.
 *
 * @property-read Schema $form
 */
class SpotifySettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-audio-lines';

    protected static string|UnitEnum|null $navigationGroup = 'Spotify';

    protected static ?string $navigationLabel = 'Spotify hesabı';

    protected static ?string $title = 'Spotify hesabı';

    protected static ?string $slug = 'spotify-hesabi';

    protected static ?int $navigationSort = 10;

    public const NOW_PLAYING = 'spotify_now_playing';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $admin = auth('admin')->user();

        return $admin instanceof Admin && $admin->isSuperAdmin();
    }

    public function mount(Settings $settings): void
    {
        $this->form->fill([self::NOW_PLAYING => $settings->get(self::NOW_PLAYING) === '1']);

        if (is_string($message = session()->pull('spotify_status'))) {
            Notification::make()->title($message)->{session()->pull('spotify_ok') ? 'success' : 'danger'}()->send();
        }
    }

    public function getSubheading(): ?string
    {
        $account = app(SpotifyAccount::class);

        return match (true) {
            ! $account->isConfigured() => 'SPOTIFY_CLIENT_ID ve SPOTIFY_CLIENT_SECRET .env dosyasında tanımlı değil.',
            $account->isConnected() => 'Bağlı hesap: '.($account->accountName() ?? '—'),
            default => 'Hesap bağlı değil. Bağlanmadan önce Spotify geliştirici panelinde uygulamanın Redirect URI listesine şu adresi ekle: '.route('admin.spotify.callback'),
        };
    }

    protected function getHeaderActions(): array
    {
        $account = app(SpotifyAccount::class);

        return [
            Action::make('connect')
                ->label($account->isConnected() ? 'Yeniden bağla' : 'Spotify hesabını bağla')
                ->icon('lucide-link')
                ->url(route('admin.spotify.connect'))
                ->visible($account->isConfigured()),
            Action::make('disconnect')
                ->label('Bağlantıyı kaldır')
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription('Playlist\'ler Spotify\'da kalır ama artık güncellenmez; "şimdi çalan" kutusu gizlenir.')
                ->visible($account->isConnected())
                ->action(function (SpotifyAccount $account, AuditLogger $audit): void {
                    $account->disconnect();
                    $audit->record('spotify.disconnected');
                    Notification::make()->success()->title('Spotify bağlantısı kaldırıldı.')->send();
                }),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Toggle::make(self::NOW_PLAYING)
                    ->label('Ana sayfada "Şu an Hova\'da çalıyor" kutusu')
                    ->helperText('Bağlı hesapta o an bir parça çalıyorsa ana sayfada gösterilir. Hesap boşta ya da özel oturumdaysa kutu görünmez.'),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('Kaydet')->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function save(Settings $settings, AuditLogger $audit): void
    {
        $value = ($this->form->getState()[self::NOW_PLAYING] ?? false) ? '1' : '0';

        if ($settings->get(self::NOW_PLAYING) !== $value) {
            $settings->put([self::NOW_PLAYING => $value]);
            $audit->record('settings.updated', changes: [self::NOW_PLAYING => ['new' => $value]]);
        }

        Notification::make()->success()->title('Ayarlar kaydedildi.')->send();
    }
}
