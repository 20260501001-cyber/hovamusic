<?php

use App\Console\Commands\TrackSpotifyReleases;
use App\Domain\Releases\SpotifyReleaseTracker;
use App\Domain\Spotify\FakeSpotifyCatalog;
use App\Domain\Spotify\SpotifyAlbum;
use App\Domain\Spotify\SpotifyCatalog;
use App\Domain\Spotify\SpotifyTrack;
use App\Enums\AdminRole;
use App\Enums\ReleaseStatus;
use App\Enums\SpotifyMatchStatus;
use App\Filament\Resources\Releases\Pages\ViewRelease;
use App\Filament\Resources\SpotifyMatches\Pages\ManageSpotifyMatches;
use App\Models\Admin;
use App\Models\Platform;
use App\Models\Release;
use App\Models\SpotifyMatch;
use App\Models\Track;
use App\Notifications\ReleaseStatusChanged;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\QueuedCommand;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    $this->catalog = app(SpotifyCatalog::class);
    Platform::query()->firstOrCreate(['slug' => 'spotify'], ['name' => 'Spotify', 'is_active' => true]);
});

function deliveredRelease(array $attributes = []): Release
{
    $release = Release::factory()->complete()->create(['upc' => '8721234567894', ...$attributes]);
    $release->tracks()->update(['isrc' => 'GXLM52600001']);
    $release->forceFill(['status' => ReleaseStatus::Delivered])->save();

    return $release->fresh();
}

it('finds delivered releases by UPC and ISRC every hour and links them without asking', function () {
    Notification::fake();
    expect($this->catalog)->toBeInstanceOf(FakeSpotifyCatalog::class);
    $release = deliveredRelease();
    Release::factory()->status(ReleaseStatus::Approved)->create(['upc' => '8721234567894']);

    $this->catalog
        ->addAlbum('8721234567894', new SpotifyAlbum('alb1', 'Gece Yarısı', 'https://open.spotify.com/album/alb1'))
        ->addTrack(new SpotifyTrack('trk1', 'Gece Yarısı', 'https://open.spotify.com/track/trk1', 'GXLM52600001', 'alb1', 'Gece Yarısı', 'https://open.spotify.com/album/alb1'));

    $this->artisan('hova:spotify-track')->assertSuccessful();

    $matches = SpotifyMatch::query()->orderBy('id')->get();
    expect($matches)->toHaveCount(2)
        ->and($matches->pluck('matched_by')->all())->toBe(['upc', 'isrc'])
        ->and($matches->pluck('release_id')->unique()->all())->toBe([$release->id])
        ->and($matches->every(fn (SpotifyMatch $m) => $m->status === SpotifyMatchStatus::Accepted))->toBeTrue()
        ->and($this->catalog->lookups)->toBe(2);

    $release->refresh();
    expect($release->status)->toBe(ReleaseStatus::Live)
        ->and($release->spotify_album_id)->toBe('alb1')
        ->and($release->storeLinks()->sole()->url)->toBe('https://open.spotify.com/album/alb1')
        ->and($release->storeLinks()->sole()->confirmed_by)->toBeNull()
        ->and($release->tracks()->sole()->spotify_track_id)->toBe('trk1')
        ->and($release->statusLogs()->latest('id')->first()->actor_type)->toBe('system');

    $this->artisan('hova:spotify-track')->assertSuccessful();
    expect(SpotifyMatch::query()->count())->toBe(2)
        ->and($this->catalog->lookups)->toBe(2);
});

it('runs the tracking and playlist jobs every hour', function () {
    $this->artisan('schedule:list')->assertSuccessful();

    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'hova:spotify-track'));

    $playlists = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'hova:label-playlists'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('5 * * * *')
        ->and($playlists->expression)->toBe('20 * * * *');
});

it('adds the Spotify link and puts the release live with one click', function () {
    Notification::fake();
    $admin = Admin::factory()->withRole(AdminRole::ReviewEditor)->create();
    $release = deliveredRelease();
    $this->catalog
        ->addAlbum('8721234567894', new SpotifyAlbum('alb1', 'Gece Yarısı', 'https://open.spotify.com/album/alb1'))
        ->addTrack(new SpotifyTrack('trk1', 'Gece Yarısı', 'https://open.spotify.com/track/trk1', 'GXLM52600001', 'alb1', 'Gece Yarısı', 'https://open.spotify.com/album/alb1'));
    app(SpotifyReleaseTracker::class)->check($release, autoAccept: false);

    app(SpotifyReleaseTracker::class)->accept(SpotifyMatch::query()->where('matched_by', 'upc')->sole(), $admin);

    $release->refresh();
    expect($release->status)->toBe(ReleaseStatus::Live)
        ->and($release->spotify_album_id)->toBe('alb1')
        ->and($release->storeLinks()->sole()->url)->toBe('https://open.spotify.com/album/alb1')
        ->and($release->tracks()->sole()->spotify_track_id)->toBe('trk1')
        ->and(SpotifyMatch::query()->pluck('status')->unique()->all())->toBe([SpotifyMatchStatus::Accepted]);

    Notification::assertSentTo($release->user, ReleaseStatusChanged::class, fn (ReleaseStatusChanged $n) => $n->log->to_status === ReleaseStatus::Live);
});

it('does not suggest a dismissed album again', function () {
    $admin = Admin::factory()->withRole(AdminRole::ReviewEditor)->create();
    $release = deliveredRelease();
    $this->catalog->addAlbum('8721234567894', new SpotifyAlbum('wrong', 'Başka Albüm', 'https://open.spotify.com/album/wrong'));
    $tracker = app(SpotifyReleaseTracker::class);

    $tracker->check($release, autoAccept: false);
    $tracker->dismiss(SpotifyMatch::query()->sole(), $admin);

    expect($tracker->check($release->fresh()))->toBe(0)
        ->and(SpotifyMatch::query()->sole()->status)->toBe(SpotifyMatchStatus::Dismissed)
        ->and($release->fresh()->status)->toBe(ReleaseStatus::Delivered);
});

it('fills in Spotify links for releases that are already live', function () {
    $release = deliveredRelease();
    $release->forceFill(['status' => ReleaseStatus::Live])->save();
    $this->catalog
        ->addAlbum('8721234567894', new SpotifyAlbum('alb1', 'Gece Yarısı', 'https://open.spotify.com/album/alb1'))
        ->addTrack(new SpotifyTrack('trk1', 'Gece Yarısı', 'https://open.spotify.com/track/trk1', 'GXLM52600001', 'alb1', 'Gece Yarısı', 'https://open.spotify.com/album/alb1'));

    $this->artisan('hova:spotify-track')->assertSuccessful();

    $release->refresh();
    expect($release->status)->toBe(ReleaseStatus::Live)
        ->and($release->storeLinks()->sole()->url)->toBe('https://open.spotify.com/album/alb1')
        ->and($release->tracks()->sole()->spotify_track_id)->toBe('trk1');
});

it('leaves an uncertain match for the admin', function () {
    $release = deliveredRelease(['upc' => null]);
    Track::factory()->for($release)->create(['position' => 2, 'isrc' => 'GXLM52600002']);
    $this->catalog
        ->addTrack(new SpotifyTrack('trk1', 'Bir', 'https://open.spotify.com/track/trk1', 'GXLM52600001', 'alb1', 'Albüm', 'https://open.spotify.com/album/alb1'))
        ->addTrack(new SpotifyTrack('trk2', 'İki', 'https://open.spotify.com/track/trk2', 'GXLM52600002', 'alb2', 'Derleme', 'https://open.spotify.com/album/alb2'));

    $this->artisan('hova:spotify-track')->assertSuccessful();

    expect($release->fresh()->status)->toBe(ReleaseStatus::Delivered)
        ->and(SpotifyMatch::query()->where('status', SpotifyMatchStatus::Pending)->count())->toBe(2);
});

it('does not search the same release again within the hour', function () {
    deliveredRelease();

    $this->artisan('hova:spotify-track')->assertSuccessful();
    $this->artisan('hova:spotify-track')->assertSuccessful();
    expect($this->catalog->lookups)->toBe(2);

    $this->travel(61)->minutes();
    $this->artisan('hova:spotify-track')->assertSuccessful();
    expect($this->catalog->lookups)->toBe(4);
});

it('searches again right away when forced', function () {
    deliveredRelease(['upc' => null]);

    $this->artisan('hova:spotify-track')->assertSuccessful();
    $this->artisan('hova:spotify-track')->assertSuccessful();
    expect($this->catalog->lookups)->toBe(1);

    $this->artisan('hova:spotify-track', ['--force' => true])->assertSuccessful();
    expect($this->catalog->lookups)->toBe(2)
        ->and(Cache::get(TrackSpotifyReleases::LAST_RUN_KEY)['checked'])->toBe(1);
});

it('starts a search from the suggestions page once per few minutes', function () {
    Queue::fake();
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(Admin::factory()->withRole(AdminRole::ReviewEditor)->withMfa()->create(), 'admin');

    Livewire::test(ManageSpotifyMatches::class)->callAction('searchNow')->assertHasNoActionErrors();
    Livewire::test(ManageSpotifyMatches::class)->callAction('searchNow');

    Queue::assertPushed(QueuedCommand::class, 1);
});

it('searches a single release from its page', function () {
    Notification::fake();
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(Admin::factory()->withRole(AdminRole::ReviewEditor)->withMfa()->create(), 'admin');
    $release = deliveredRelease();
    $this->catalog->addAlbum('8721234567894', new SpotifyAlbum('alb1', 'Gece Yarısı', 'https://open.spotify.com/album/alb1'));

    Livewire::test(ViewRelease::class, ['record' => $release->ulid])
        ->assertActionVisible('searchSpotify')
        ->callAction('searchSpotify')
        ->assertHasNoActionErrors();

    expect($release->fresh()->spotify_album_id)->toBe('alb1')
        ->and($release->fresh()->status)->toBe(ReleaseStatus::Live);
});
