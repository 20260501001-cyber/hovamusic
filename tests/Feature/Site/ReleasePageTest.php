<?php

use App\Enums\ReleaseStatus;
use App\Models\Platform;
use App\Models\Release;
use App\Models\ReleaseSubscriber;
use App\Models\User;
use App\Notifications\ReleaseNowLive;
use App\Notifications\SpotifyPitchReminder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

it('shows an approved release with a notify form and hides drafts', function () {
    $release = Release::factory()->status(ReleaseStatus::Approved)->complete(3)->create(['title' => 'Gece Treni']);

    $this->get(route('release-page.show', $release))
        ->assertOk()
        ->assertSee('Gece Treni')
        ->assertSee(__('site.release_page.notify_title'))
        ->assertSee('noindex', false);

    $draft = Release::factory()->complete()->create();
    $this->get(route('release-page.show', $draft))->assertNotFound();
});

it('lists store links and the Spotify player once the release is live', function () {
    $release = Release::factory()->status(ReleaseStatus::Live)->complete()->create(['spotify_album_id' => '4aawyAB9vmqN3uQ7FjRGTy']);
    $platform = Platform::query()->firstOrCreate(['slug' => 'spotify'], ['name' => 'Spotify', 'is_active' => true]);
    $release->storeLinks()->create(['platform_id' => $platform->id, 'url' => 'https://open.spotify.com/album/4aawyAB9vmqN3uQ7FjRGTy']);

    $response = $this->get(route('release-page.show', $release))->assertOk();

    $response->assertSee('https://open.spotify.com/album/4aawyAB9vmqN3uQ7FjRGTy', false)
        ->assertSee('https://open.spotify.com/embed/album/4aawyAB9vmqN3uQ7FjRGTy', false)
        ->assertDontSee(__('site.release_page.notify_title'));

    expect($response->headers->get('Content-Security-Policy'))->toContain('frame-src https://challenges.cloudflare.com https://open.spotify.com');
});

it('stores a notify request once, encrypted, and requires consent', function () {
    $release = Release::factory()->status(ReleaseStatus::Delivered)->complete()->create();

    $this->post(route('release-page.subscribe', $release), ['email' => 'dinleyici@example.com'])
        ->assertSessionHasErrors('consent', null, 'subscribe');

    $this->post(route('release-page.subscribe', $release), ['email' => 'Dinleyici@Example.com', 'consent' => '1'])->assertRedirect();
    $this->post(route('release-page.subscribe', $release), ['email' => 'dinleyici@example.com', 'consent' => '1'])->assertRedirect();

    $subscriber = ReleaseSubscriber::query()->sole();

    expect($subscriber->email)->toBe('dinleyici@example.com')
        ->and(DB::table('release_subscribers')->value('email'))->not->toContain('dinleyici');
});

it('emails subscribers when the release goes live and deletes their addresses', function () {
    Notification::fake();
    $release = Release::factory()->status(ReleaseStatus::Delivered)->complete()->create();
    $release->subscribers()->create(['email' => 'a@example.com', 'email_hash' => ReleaseSubscriber::hash('a@example.com'), 'consented_at' => now()]);

    $this->artisan('hova:release-notify')->assertSuccessful();
    Notification::assertNothingSent();

    $release->forceFill(['status' => ReleaseStatus::Live])->save();
    $this->artisan('hova:release-notify')->assertSuccessful();

    Notification::assertSentOnDemand(ReleaseNowLive::class, fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'a@example.com');
    expect(ReleaseSubscriber::query()->count())->toBe(0);
});

it('reminds the owner to pitch on Spotify once, at least seven days before release', function () {
    Notification::fake();
    $owner = User::factory()->create();
    $soon = Release::factory()->for($owner)->status(ReleaseStatus::Approved)->create(['release_date' => today()->addDays(10)]);
    $tooLate = Release::factory()->for($owner)->status(ReleaseStatus::Approved)->create(['release_date' => today()->addDays(3)]);
    $tooEarly = Release::factory()->for($owner)->status(ReleaseStatus::Delivered)->create(['release_date' => today()->addDays(60)]);

    $this->artisan('hova:pitch-reminders')->assertSuccessful();
    $this->artisan('hova:pitch-reminders')->assertSuccessful();

    Notification::assertSentToTimes($owner, SpotifyPitchReminder::class, 1);
    expect($soon->fresh()->pitch_reminded_at)->not->toBeNull()
        ->and($tooLate->fresh()->pitch_reminded_at)->toBeNull()
        ->and($tooEarly->fresh()->pitch_reminded_at)->toBeNull();
});

it('shows the release page link and the pitch tip to the owner', function () {
    $owner = User::factory()->create();
    $release = Release::factory()->for($owner)->status(ReleaseStatus::Approved)->complete()->create(['release_date' => today()->addDays(12)]);

    $this->actingAs($owner)->get(route('panel.releases.show', $release))
        ->assertOk()
        ->assertSee(route('release-page.show', $release))
        ->assertSee(__('release.show.pitch_title'));
});
