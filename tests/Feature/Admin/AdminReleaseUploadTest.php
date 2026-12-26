<?php

use App\Domain\Billing\ManualPlans;
use App\Domain\Plans\PlanGate;
use App\Domain\Releases\AdminReleaseUploads;
use App\Enums\AdminRole;
use App\Enums\ReleaseStatus;
use App\Events\PlanBecameActive;
use App\Filament\Pages\AdminReleaseBuilder;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Models\Admin;
use App\Models\Plan;
use App\Models\Release;
use App\Models\User;
use App\Notifications\ReleaseStatusChanged;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->admin = Admin::factory()->withRole(AdminRole::SuperAdmin)->withMfa()->create();
    $this->actingAs($this->admin, 'admin');
});

function adminDraft(?User $owner = null): Release
{
    $release = Release::factory()->for($owner ?? User::factory()->create())->complete()->create();
    $release->forceFill(['uploaded_by_admin_id' => test()->admin->id])->save();

    return $release->fresh();
}

it('starts a release for a user with a new artist profile and opens the builder', function () {
    $user = User::factory()->create();

    Livewire::test(ViewUser::class, ['record' => $user->ulid])
        ->callAction('uploadRelease', data: ['title' => 'Gece Yarısı', 'type' => 'single', 'artist' => null, 'new_artist' => 'Deniz'])
        ->assertHasNoActionErrors()
        ->assertRedirect();

    $release = $user->releases()->sole();
    expect($release->uploaded_by_admin_id)->toBe($this->admin->id)
        ->and($release->title)->toBe('Gece Yarısı')
        ->and($release->status)->toBe(ReleaseStatus::Draft)
        ->and($user->artists()->sole()->name)->toBe('Deniz')
        ->and($release->artists()->sole()->name)->toBe('Deniz');

    $this->get(AdminReleaseBuilder::getUrl(['yayin' => $release->ulid]))->assertOk()->assertSee('Gece Yarısı')->assertSee('Parça ekle');
});

it('approves a complete admin draft without review, plan or limit', function () {
    Notification::fake();
    $release = adminDraft();

    expect(app(AdminReleaseUploads::class)->approve($release, $this->admin))->toBe([]);

    $release->refresh();
    expect($release->status)->toBe(ReleaseStatus::Approved)
        ->and($release->statusLogs()->latest('id')->first()->actor_type)->toBe('admin')
        ->and(app(PlanGate::class)->usage($release->user)['releases_used'])->toBe(0)
        ->and($release->user->consents()->count())->toBe(0);
    Notification::assertSentTo($release->user, ReleaseStatusChanged::class);
});

it('lists what is missing before approval', function () {
    $release = app(AdminReleaseUploads::class)->start(User::factory()->create(), $this->admin, 'Taslak', null, null, null);

    $issues = app(AdminReleaseUploads::class)->approve($release, $this->admin);

    expect($issues)->not->toBeEmpty()
        ->and($release->fresh()->status)->toBe(ReleaseStatus::Draft);
});

it('keeps admin drafts away from the user until approved', function () {
    $release = adminDraft();
    $release->forceFill(['title' => 'Hazırlanan Gizli Yayın'])->save();
    $owner = $release->user;

    expect($owner->can('update', $release))->toBeFalse()
        ->and($owner->can('delete', $release))->toBeFalse();

    $this->actingAs($owner)->get(route('panel.releases.index'))->assertOk()->assertDontSee('Hazırlanan Gizli Yayın');
});

it('takes audio uploads only for admin drafts', function () {
    Storage::fake('private');
    $draft = adminDraft();
    $other = Release::factory()->complete()->create();
    $payload = fn (Release $release): array => ['track' => $release->tracks()->first()->ulid, 'name' => 'parca.wav', 'size' => 2048, 'fingerprint' => 'abc'];

    $this->postJson(route('admin.release-uploads.store'), $payload($draft))->assertCreated()->assertJsonStructure(['id', 'url', 'offset', 'chunk_size']);
    $this->postJson(route('admin.release-uploads.store'), $payload($other))->assertNotFound();
});

it('assigns a plan without payment and takes it back', function () {
    Event::fake([PlanBecameActive::class]);
    $user = User::factory()->create();
    $plan = Plan::query()->create([
        'name' => 'Pro', 'audience' => $user->account_type, 'interval' => 'year', 'price_usd' => '49.00',
        'release_limit' => 10, 'artist_limit' => 3, 'revenue_share_pct' => '80.00', 'is_active' => true, 'polar_product_id' => 'prod_manual_test',
    ]);

    Livewire::test(ViewUser::class, ['record' => $user->ulid])
        ->callAction('assignPlan', data: ['plan_id' => $plan->id, 'duration' => '6', 'note' => 'Kampanya'])
        ->assertHasNoActionErrors();

    $subscription = $user->activeSubscription();
    expect($subscription->provider)->toBe(ManualPlans::PROVIDER)
        ->and($subscription->plan->is($plan))->toBeTrue()
        ->and($subscription->current_period_end->isSameDay(now()->addMonths(6)))->toBeTrue()
        ->and($user->planHistory()->whereNull('ends_at')->sole()->revenue_share_pct)->toEqual('80.00');
    Event::assertDispatched(PlanBecameActive::class);

    Livewire::test(ViewUser::class, ['record' => $user->ulid])->callAction('revokePlan')->assertHasNoActionErrors();

    expect($user->fresh()->activeSubscription())->toBeNull()
        ->and($user->planHistory()->whereNull('ends_at')->exists())->toBeFalse();
});
