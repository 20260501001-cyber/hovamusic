<?php

namespace App\Filament\Resources\Users\Pages;

use App\Domain\Billing\ManualPlans;
use App\Domain\Releases\AdminReleaseUploads;
use App\Domain\Users\AccountStatusChanger;
use App\Domain\Users\Impersonation;
use App\Enums\ReleaseType;
use App\Enums\UserStatus;
use App\Filament\Pages\AdminReleaseBuilder;
use App\Filament\Resources\Releases\Actions\ReleaseActions;
use App\Filament\Resources\Users\UserResource;
use App\Models\Plan;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Carbon;

/**
 * @property User $record
 */
class ViewUser extends ViewRecord
{
    protected static string $resource = UserResource::class;

    public function getTitle(): string
    {
        return $this->record->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('impersonate')
                ->label('Kullanıcı olarak görüntüle')
                ->icon('lucide-eye')
                ->color('gray')
                ->authorize('impersonate')
                ->modalDescription('Kullanıcı panelini bu kullanıcının gördüğü gibi açarsın. Yalnızca görüntüleme yapılır; değişiklik engellenir. Başlangıç, bitiş ve sebep kaydedilir.')
                ->modalSubmitActionLabel('Görüntülemeyi başlat')
                ->schema([
                    Textarea::make('reason')->label('Sebep (zorunlu)')->rows(3)->minLength(5)->maxLength(500)->required(),
                ])
                ->action(function (array $data): void {
                    app(Impersonation::class)->start(ReleaseActions::admin(), $this->record, $data['reason'], request());

                    $this->redirect(route('panel.dashboard'));
                }),
            Action::make('uploadRelease')
                ->label('Yayın yükle')
                ->icon('lucide-upload')
                ->visible(fn (): bool => auth('admin')->user()?->isReviewer() ?? false)
                ->modalHeading('Kullanıcı adına yayın yükle')
                ->modalDescription('Yayın bu kullanıcının hesabına açılır. Sonraki sayfada kapak, parçalar ve ses dosyalarını yüklersin; onaylayınca inceleme atlanır ve yayın "Onaylandı" olur. Plan ve yayın limitine bakılmaz, limite de sayılmaz.')
                ->modalSubmitActionLabel('Devam et')
                ->schema([
                    TextInput::make('title')->label('Yayın adı')->required()->maxLength(200),
                    Select::make('type')->label('Tür')->required()
                        ->options(collect(ReleaseType::cases())->mapWithKeys(fn (ReleaseType $type): array => [$type->value => $type->label()])->all()),
                    Select::make('artist')->label('Ana sanatçı')
                        ->options(fn (): array => $this->record->artists()->orderBy('name')->pluck('name', 'ulid')->all())
                        ->placeholder('Yeni sanatçı profili oluştur')
                        ->live(),
                    TextInput::make('new_artist')->label('Yeni sanatçı adı')->maxLength(150)
                        ->visible(fn (Get $get): bool => blank($get('artist')))
                        ->required(fn (Get $get): bool => blank($get('artist'))),
                ])
                ->action(function (array $data): void {
                    $release = app(AdminReleaseUploads::class)->start(
                        $this->record,
                        ReleaseActions::admin(),
                        (string) $data['title'],
                        $data['type'] ?? null,
                        filled($data['artist'] ?? null) ? (string) $data['artist'] : null,
                        $data['new_artist'] ?? null,
                    );

                    $this->redirect(AdminReleaseBuilder::getUrl(['yayin' => $release->ulid]));
                }),
            Action::make('assignPlan')
                ->label('Plan ata')
                ->icon('lucide-badge-check')
                ->color('gray')
                ->visible(fn (): bool => auth('admin')->user()?->canManageFinance() ?? false)
                ->modalDescription(fn (): string => 'Ödeme alınmadan plan verilir; plan geçmişi yazılır ve bloke kazanç serbest kalır.'
                    .($this->record->activeSubscription()?->provider === 'polar' ? ' Kullanıcının Polar\'dan ödenen aktif bir planı da var; ikisinden dönemi en geç biteni geçerli olur.' : '')
                    .(app(ManualPlans::class)->activeManual($this->record) !== null ? ' Daha önce atanmış plan kapatılıp yenisi başlar.' : ''))
                ->modalSubmitActionLabel('Planı ata')
                ->schema([
                    Select::make('plan_id')->label('Plan')->required()
                        ->options(fn (): array => Plan::query()->where('is_active', true)->orderBy('price_usd')->get()
                            ->mapWithKeys(fn (Plan $plan): array => [$plan->id => $plan->name.' ('.$plan->audience->label().', %'.$plan->revenue_share_pct.')'])->all()),
                    Select::make('duration')->label('Süre')->required()->default('12')->live()
                        ->options(['1' => '1 ay', '3' => '3 ay', '6' => '6 ay', '12' => '1 yıl', 'forever' => 'Süresiz', 'custom' => 'Tarih seç']),
                    DatePicker::make('until')->label('Bitiş tarihi')->native(false)->minDate(now()->addDay())
                        ->visible(fn (Get $get): bool => $get('duration') === 'custom')
                        ->required(fn (Get $get): bool => $get('duration') === 'custom'),
                    Textarea::make('note')->label('Not (denetim kaydına yazılır)')->rows(2)->maxLength(500),
                ])
                ->action(function (array $data): void {
                    $until = match ($data['duration']) {
                        'forever' => null,
                        'custom' => Carbon::parse($data['until']),
                        default => now()->addMonths((int) $data['duration']),
                    };
                    $plan = Plan::query()->findOrFail($data['plan_id']);
                    app(ManualPlans::class)->assign($this->record, $plan, $until, ReleaseActions::admin(), $data['note'] ?? null);

                    Notification::make()->success()->title($plan->name.' atandı.')
                        ->body($until === null ? 'Süresiz.' : $until->format('d.m.Y').' tarihine kadar.')->send();
                }),
            Action::make('revokePlan')
                ->label('Atanan planı kaldır')
                ->icon('lucide-badge-x')
                ->color('danger')
                ->visible(fn (): bool => (auth('admin')->user()?->canManageFinance() ?? false) && app(ManualPlans::class)->activeManual($this->record) !== null)
                ->requiresConfirmation()
                ->modalDescription('Admin tarafından atanmış plan hemen sona erer. Polar\'dan ödenen abonelikler etkilenmez.')
                ->action(function (): void {
                    app(ManualPlans::class)->revoke($this->record, ReleaseActions::admin());
                    Notification::make()->success()->title('Atanan plan kaldırıldı.')->send();
                }),
            Action::make('revenueShare')
                ->label('Gelir payı')
                ->icon('lucide-percent')
                ->color('gray')
                ->visible(fn (): bool => auth('admin')->user()?->canManageFinance() ?? false)
                ->modalDescription('Özel anlaşma oranı girersen bu kullanıcıya plan oranı yerine bu oran uygulanır (önizlemedeki ve sonraki raporlarda). Boş bırakırsan plan oranına döner. Onaylanmış raporlar değişmez.')
                ->fillForm(fn (): array => ['revenue_share_pct' => $this->record->revenue_share_pct !== null ? (string) $this->record->revenue_share_pct : null])
                ->schema([
                    TextInput::make('revenue_share_pct')->label('Özel gelir payı')->suffix('%')
                        ->helperText('Ana dağıtıcı payı düşüldükten sonra kalan tutarın yüzdesi.')
                        ->numeric()->minValue(0)->maxValue(100)->step('0.01'),
                ])
                ->action(function (array $data): void {
                    $before = $this->record->revenue_share_pct !== null ? (string) $this->record->revenue_share_pct : null;
                    $value = filled($data['revenue_share_pct'] ?? null) ? (string) BigDecimal::of((string) $data['revenue_share_pct'])->toScale(2, RoundingMode::HalfUp) : null;
                    $this->record->forceFill(['revenue_share_pct' => $value])->save();
                    app(AuditLogger::class)->record('user.revenue_share_changed', $this->record, ['revenue_share_pct' => ['old' => $before, 'new' => $value]]);
                    Notification::make()->success()->title($value === null ? 'Plan oranına dönüldü.' : 'Özel gelir payı kaydedildi: %'.$value)
                        ->body('Önizlemedeki raporları "Yeniden hesapla" ile güncelle.')->send();
                }),
            $this->statusAction('suspend', 'Askıya al', 'lucide-pause', 'warning', UserStatus::Suspended),
            $this->statusAction('ban', 'Banla', 'lucide-ban', 'danger', UserStatus::Banned),
            Action::make('reactivate')
                ->label('Hesabı yeniden aç')
                ->icon('lucide-rotate-ccw')
                ->color('success')
                ->authorize('update')
                ->visible(fn (): bool => $this->record->status !== UserStatus::Active)
                ->requiresConfirmation()
                ->schema([
                    Textarea::make('reason')->label('Not')->rows(3)->maxLength(500),
                ])
                ->action(function (array $data): void {
                    app(AccountStatusChanger::class)->change($this->record, UserStatus::Active, ReleaseActions::admin(), $data['reason'] ?? null);
                    Notification::make()->success()->title('Hesap yeniden açıldı.')->send();
                }),
        ];
    }

    private function statusAction(string $name, string $label, string $icon, string $color, UserStatus $status): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color($color)
            ->authorize('update')
            ->visible(fn (): bool => $this->record->status !== $status)
            ->modalDescription('Kullanıcı oturumdan çıkarılır ve giriş yapamaz. Sebep kaydedilir.')
            ->modalSubmitActionLabel($label)
            ->schema([
                Textarea::make('reason')->label('Sebep (zorunlu)')->rows(3)->maxLength(500)->required(),
            ])
            ->action(function (array $data) use ($status, $label): void {
                app(AccountStatusChanger::class)->change($this->record, $status, ReleaseActions::admin(), $data['reason']);
                Notification::make()->success()->title($label.' işlemi yapıldı.')->send();
            });
    }
}
