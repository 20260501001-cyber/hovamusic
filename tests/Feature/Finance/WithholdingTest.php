<?php

use App\Domain\Finance\Ledger;
use App\Domain\Finance\WithdrawalNotAllowed;
use App\Domain\Finance\Withdrawals;
use App\Enums\AdminRole;
use App\Enums\LedgerEntryType;
use App\Models\Admin;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->user = User::factory()->create();
    $this->admin = Admin::factory()->withRole(AdminRole::Finance)->create();
    $this->withdrawals = app(Withdrawals::class);
    $this->ledger = app(Ledger::class);
    readyForWithdrawal($this->user);
    credit($this->user, '200');
});

/**
 * @param  array<string, string|null>  $data
 */
function setResidence(User $user, array $data): void
{
    $form = $user->taxForms()->sole();
    $form->data = array_merge($form->data, $data);
    $form->save();
}

it('withholds nothing while the rates are left at the default of zero', function () {
    $withdrawal = $this->withdrawals->request($this->user, '100');
    $this->withdrawals->approve($withdrawal, $this->admin);
    $paid = $this->withdrawals->markPaid($withdrawal, $this->admin, '0', '3300', null);

    expect((string) $paid->withholding_rate)->toBe('0.00')
        ->and((string) $paid->withholding_usd)->toBe('0.00')
        ->and((string) $paid->net_usd)->toBe('100.00')
        ->and(LedgerEntry::query()->where('type', LedgerEntryType::WithholdingTax)->exists())->toBeFalse();
});

it('applies the treaty rate to a declared treaty claim and posts the tax as its own ledger entry', function () {
    app(Settings::class)->put(['withholding_rate_pct' => '20', 'withholding_treaty_rate_pct' => '10', 'wise_fee_fixed_usd' => '1', 'wise_fee_pct' => '0']);

    $withdrawal = $this->withdrawals->request($this->user, '150');

    expect((string) $withdrawal->withholding_rate)->toBe('10.00')
        ->and((string) $withdrawal->estimated_withholding_usd)->toBe('15.00');

    // Oran talep anında sabitlenir; sonradan değişse de bu ödeme etkilenmez.
    app(Settings::class)->put(['withholding_treaty_rate_pct' => '5']);

    $this->withdrawals->approve($withdrawal, $this->admin);
    $paid = $this->withdrawals->markPaid($withdrawal, $this->admin, '1', '4500', 'W-9');
    $balances = $this->ledger->balances($this->user);

    expect((string) $paid->withholding_usd)->toBe('15.00')
        ->and((string) $paid->net_usd)->toBe('134.00')
        ->and((string) LedgerEntry::query()->where('type', LedgerEntryType::WithholdingTax)->sole()->amount_usd)->toBe('-15.000000')
        ->and((string) LedgerEntry::query()->where('type', LedgerEntryType::WithdrawalPaid)->sole()->amount_usd)->toBe('-134.000000')
        ->and((string) $balances->reserved)->toBe('0.000000')
        ->and((string) $balances->available)->toBe('50.000000');
});

it('uses the base rate without a treaty claim and nothing for UK residents', function () {
    app(Settings::class)->put(['withholding_rate_pct' => '20', 'withholding_treaty_rate_pct' => '10']);

    setResidence($this->user, ['treaty_claim' => null]);
    $base = $this->withdrawals->request($this->user, '100');
    expect((string) $base->withholding_rate)->toBe('20.00');
    $this->withdrawals->reject($base, $this->admin, 'Test');

    setResidence($this->user, ['residence_country' => 'GB']);
    $uk = $this->withdrawals->request($this->user, '100');
    expect((string) $uk->withholding_rate)->toBe('0.00')
        ->and((string) $uk->estimated_withholding_usd)->toBe('0.00');
});

it('refuses a payment where the fee and the tax would take the whole amount', function () {
    app(Settings::class)->put(['withholding_rate_pct' => '20', 'withholding_treaty_rate_pct' => '20']);

    $withdrawal = $this->withdrawals->request($this->user, '100');
    $this->withdrawals->approve($withdrawal, $this->admin);

    expect(fn () => $this->withdrawals->markPaid($withdrawal, $this->admin, '80', '1', null))->toThrow(WithdrawalNotAllowed::class, __('finance.withdrawals.errors.fee'));
});

it('shows the estimated tax on the withdrawal page only when a rate applies', function () {
    $this->actingAs($this->user)->get(route('panel.withdrawals.index'))->assertOk()->assertDontSee('data-withholding-output', false);

    app(Settings::class)->put(['withholding_treaty_rate_pct' => '10']);

    $this->actingAs($this->user)->get(route('panel.withdrawals.index'))
        ->assertOk()
        ->assertSee('data-withholding-pct="10"', false)
        ->assertSee(__('finance.withdrawals_page.withholding_estimate', ['rate' => '10']));
});
