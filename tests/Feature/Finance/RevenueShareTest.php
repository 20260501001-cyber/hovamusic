<?php

use App\Domain\Finance\Ledger;
use App\Domain\Finance\PlatformEarnings;
use App\Domain\Finance\ReportApproval;
use App\Domain\Finance\ReportImporter;
use App\Domain\Finance\ShareResolver;
use App\Enums\AdminRole;
use App\Enums\LedgerBucket;
use App\Filament\Pages\PlatformEarningsPage;
use App\Models\Admin;
use App\Models\PlanHistory;
use App\Models\Release;
use App\Models\ReportImport;
use App\Models\ReportMapping;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('private');
    Notification::fake();

    $this->admin = Admin::factory()->withRole(AdminRole::Finance)->create();
    $this->artist = User::factory()->create();
    planHistory($this->artist, '80.00', '2025-01-01');
    activePlan($this->artist);
    $release = Release::factory()->for($this->artist)->complete()->create();
    $release->tracks()->first()->forceFill(['isrc' => 'TRABC2600009'])->save();
});

function shareReport(?string $cut = null): ReportImport
{
    $path = believeCsv([['month' => '2026-08', 'isrc' => 'TRABC2600009', 'net' => '10.00', 'currency' => 'USD']]);

    return app(ReportImporter::class)
        ->upload($path, 'rapor.csv', ReportMapping::query()->where('is_default', true)->firstOrFail(), null, test()->admin, $cut)
        ->refresh();
}

it('takes the distributor share first and applies the user share to the rest', function () {
    app(Settings::class)->put(['distributor_cut_pct' => '10']);

    $import = shareReport();

    expect((string) $import->distributor_cut_pct)->toBe('10.00')
        ->and($import->totals['users_usd'])->toBe('7.200000')
        ->and($import->totals['distributor_usd'])->toBe('1.000000');

    app(ReportApproval::class)->approve($import, $this->admin);

    expect((string) app(Ledger::class)->balance($this->artist, LedgerBucket::Available))->toBe('7.200000');
});

it('lets a single report use its own distributor share', function () {
    app(Settings::class)->put(['distributor_cut_pct' => '10']);

    expect(shareReport('20')->totals['users_usd'])->toBe('6.400000');
});

it('uses a custom deal instead of the plan share', function () {
    $this->artist->forceFill(['revenue_share_pct' => '90'])->save();

    expect(app(ShareResolver::class)->shareFor($this->artist->id, now()))->toBe('90.00')
        ->and(shareReport('10')->totals['users_usd'])->toBe('8.100000');
});

it('falls back to the plan share when the custom deal is removed', function () {
    $this->artist->forceFill(['revenue_share_pct' => '90'])->save();
    $this->artist->forceFill(['revenue_share_pct' => null])->save();

    expect(shareReport()->totals['users_usd'])->toBe('8.000000');
});

it('applies a lowered plan share to current subscribers', function () {
    $history = PlanHistory::query()->where('user_id', $this->artist->id)->whereNull('ends_at')->firstOrFail();
    $history->plan->forceFill(['revenue_share_pct' => '70.00'])->save();

    PlanHistory::query()->where('plan_id', $history->plan_id)->whereNull('ends_at')->update(['revenue_share_pct' => $history->plan->revenue_share_pct]);

    expect(app(ShareResolver::class)->shareFor($this->artist->id, now()))->toBe('70.00');
});

it('shows what is left to the platform after the distributor and user shares', function () {
    app(Settings::class)->put(['distributor_cut_pct' => '10']);
    $path = believeCsv([
        ['month' => '2026-08', 'isrc' => 'TRABC2600009', 'net' => '10.00', 'currency' => 'USD'],
        ['month' => '2026-08', 'isrc' => 'XXXXX0000001', 'net' => '5.00', 'currency' => 'USD'],
    ]);
    $import = app(ReportImporter::class)
        ->upload($path, 'rapor.csv', ReportMapping::query()->where('is_default', true)->firstOrFail(), null, $this->admin)
        ->refresh();

    expect(app(PlatformEarnings::class)->forImport($import))->toBe([
        'gross' => '15.00', 'distributor' => '1.50', 'users' => '7.20', 'unmatched' => '4.50', 'platform' => '1.80',
    ])->and(app(PlatformEarnings::class)->monthly())->toBe([]);

    app(ReportApproval::class)->approve($import, $this->admin);

    expect(app(PlatformEarnings::class)->monthly(2026))->toBe([
        ['month' => '2026-08', 'gross' => '15.00', 'distributor' => '1.50', 'users' => '7.20', 'unmatched' => '4.50', 'platform' => '1.80'],
    ]);

    $this->actingAs(Admin::factory()->withRole(AdminRole::Finance)->withMfa()->create(), 'admin')->get(PlatformEarningsPage::getUrl())
        ->assertOk()->assertSee('Platforma kalan')->assertSee('Ağustos 2026');

    $this->actingAs(Admin::factory()->withRole(AdminRole::ReviewEditor)->withMfa()->create(), 'admin')
        ->get(PlatformEarningsPage::getUrl())->assertForbidden();
});
