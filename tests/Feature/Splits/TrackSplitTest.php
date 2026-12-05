<?php

use App\Domain\Finance\Ledger;
use App\Domain\Finance\ReportApproval;
use App\Domain\Finance\ReportImporter;
use App\Domain\Splits\TrackSplits;
use App\Enums\AdminRole;
use App\Enums\LedgerBucket;
use App\Enums\SplitStatus;
use App\Models\Admin;
use App\Models\ExchangeRate;
use App\Models\Release;
use App\Models\ReportImport;
use App\Models\ReportMapping;
use App\Models\TrackSplit;
use App\Models\User;
use App\Notifications\SplitAnswered;
use App\Notifications\SplitInvitation;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('private');
    Notification::fake();

    $this->admin = Admin::factory()->withRole(AdminRole::Finance)->create();
    $this->owner = User::factory()->create();
    planHistory($this->owner, '80.00', '2025-01-01');
    activePlan($this->owner);
    $this->release = Release::factory()->for($this->owner)->complete()->create();
    $this->track = $this->release->tracks()->first();
    $this->track->forceFill(['isrc' => 'TRABC2600001'])->save();

    // Paylaşım alıcısının planı yok.
    $this->producer = User::factory()->create(['email' => 'produktor@example.test']);

    ExchangeRate::query()->create(['period' => '2026-08', 'from_currency' => 'EUR', 'to_currency' => 'USD', 'rate' => '1.10']);
});

function splitReport(): ReportImport
{
    $path = believeCsv([
        ['month' => '2026-08', 'isrc' => 'TRABC2600001', 'net' => '10,00', 'currency' => 'EUR', 'quantity' => 2500],
    ]);

    return app(ReportImporter::class)
        ->upload($path, 'rapor.csv', ReportMapping::query()->where('is_default', true)->firstOrFail(), null, test()->admin)
        ->refresh();
}

it('invites a collaborator by email and lets only that account accept', function () {
    $this->actingAs($this->owner)
        ->post(route('panel.splits.store'), ['track' => $this->track->ulid, 'email' => 'Produktor@Example.test', 'share_pct' => '25'])
        ->assertSessionHasNoErrors();

    $split = TrackSplit::query()->sole();
    expect($split->status)->toBe(SplitStatus::Pending)
        ->and((string) $split->share_pct)->toBe('25.00');
    Notification::assertSentTo(new AnonymousNotifiable, SplitInvitation::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'Produktor@Example.test');

    $stranger = User::factory()->create();
    $this->actingAs($stranger)->post(route('panel.splits.accept', $split))->assertNotFound();

    $this->actingAs($this->producer)->get(route('panel.splits.index'))->assertOk()->assertSee($this->track->title);
    $this->actingAs($this->producer)->post(route('panel.splits.accept', $split))->assertSessionHasNoErrors();

    expect($split->fresh()->status)->toBe(SplitStatus::Accepted)
        ->and($split->fresh()->recipient_id)->toBe($this->producer->id);
    Notification::assertSentTo($this->owner, SplitAnswered::class);
});

it('does not let a track be shared beyond one hundred percent or with the owner', function () {
    $splits = app(TrackSplits::class);
    $splits->invite($this->owner, $this->track, 'a@example.test', '60');

    $this->actingAs($this->owner)
        ->post(route('panel.splits.store'), ['track' => $this->track->ulid, 'email' => 'b@example.test', 'share_pct' => '40.01'])
        ->assertSessionHasErrorsIn('split', 'split');
    $this->post(route('panel.splits.store'), ['track' => $this->track->ulid, 'email' => $this->owner->email, 'share_pct' => '5'])
        ->assertSessionHasErrorsIn('split', 'split');
    $this->post(route('panel.splits.store'), ['track' => $this->track->ulid, 'email' => 'b@example.test', 'share_pct' => '40'])
        ->assertSessionHasNoErrors();

    expect(TrackSplit::query()->count())->toBe(2);
});

it('only lets the release owner open a split', function () {
    $this->actingAs($this->producer)
        ->post(route('panel.splits.store'), ['track' => $this->track->ulid, 'email' => 'x@example.test', 'share_pct' => '10'])
        ->assertForbidden();
});

it('credits the accepted share to the collaborator, withdrawable without a plan', function () {
    $splits = app(TrackSplits::class);
    $split = $splits->invite($this->owner, $this->track, $this->producer->email, '25');
    $splits->answer($split, $this->producer, true);

    // 10 EUR × 1,10 = 11 USD × %80 = 8,80; %25'i yapımcıya.
    app(ReportApproval::class)->approve(splitReport(), $this->admin);
    $ledger = app(Ledger::class);

    expect((string) $ledger->balance($this->owner, LedgerBucket::Available))->toBe('6.600000')
        ->and((string) $ledger->balance($this->producer, LedgerBucket::Available))->toBe('2.200000')
        ->and((string) $ledger->balance($this->producer, LedgerBucket::Blocked))->toBe('0.000000');
});

it('ignores pending and ended splits and reverses split earnings with the report', function () {
    $splits = app(TrackSplits::class);
    $pending = $splits->invite($this->owner, $this->track, 'bekleyen@example.test', '10');
    $ended = $splits->invite($this->owner, $this->track, $this->producer->email, '50');
    $splits->answer($ended, $this->producer, true);
    $splits->end($ended->fresh());

    $import = app(ReportApproval::class)->approve(splitReport(), $this->admin);
    $ledger = app(Ledger::class);

    expect((string) $ledger->balance($this->owner, LedgerBucket::Available))->toBe('8.800000')
        ->and((string) $ledger->balance($this->producer, LedgerBucket::Available))->toBe('0.000000')
        ->and($pending->fresh()->status)->toBe(SplitStatus::Pending);

    // Yeni paylaşım: geri alınan raporla birlikte alıcının kaydı da ters kayıtla kapanır.
    $active = $splits->invite($this->owner, $this->track, $this->producer->email, '50');
    $splits->answer($active, $this->producer, true);
    app(ReportApproval::class)->reverse($import, $this->admin, 'Hatalı dosya');
    $second = app(ReportApproval::class)->approve(splitReport(), $this->admin);
    expect((string) $ledger->balance($this->producer, LedgerBucket::Available))->toBe('4.400000');

    app(ReportApproval::class)->reverse($second, $this->admin, 'Yine hatalı');
    expect((string) $ledger->balance($this->producer, LedgerBucket::Available))->toBe('0.000000')
        ->and((string) $ledger->balance($this->owner, LedgerBucket::Available))->toBe('0.000000');
});

it('lets the recipient leave a split', function () {
    $splits = app(TrackSplits::class);
    $split = $splits->invite($this->owner, $this->track, $this->producer->email, '25');
    $splits->answer($split, $this->producer, true);

    $this->actingAs(User::factory()->create())->post(route('panel.splits.end', $split))->assertNotFound();
    $this->actingAs($this->producer)->post(route('panel.splits.end', $split))->assertSessionHasNoErrors();

    expect($split->fresh()->status)->toBe(SplitStatus::Ended);
});

it('shows the split card on the release page to its owner', function () {
    $this->actingAs($this->owner)->get(route('panel.releases.show', $this->release))
        ->assertOk()
        ->assertSee(__('splits.form.submit'));
});
