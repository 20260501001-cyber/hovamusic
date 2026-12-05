<?php

use App\Domain\Playlists\LabelPlaylists;
use App\Domain\Spotify\SpotifyAccount;
use App\Enums\AdminRole;
use App\Enums\ReleaseStatus;
use App\Filament\Pages\SpotifySettings;
use App\Filament\Resources\LabelPlaylists\LabelPlaylistResource;
use App\Models\Admin;
use App\Models\LabelPlaylist;
use App\Models\Release;
use App\Support\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('private');
    config(['services.spotify.client_id' => 'cid', 'services.spotify.client_secret' => 'secret']);
    app()->forgetInstance(SpotifyAccount::class);
});

function fakeSpotifyAccountApi(array $playlistUris = []): void
{
    Http::fake([
        'accounts.spotify.com/api/token' => Http::response(['access_token' => 'user-token', 'refresh_token' => 'refresh-1', 'expires_in' => 3600]),
        'api.spotify.com/v1/me' => Http::response(['id' => 'hovamusic', 'display_name' => 'Hova Music']),
        'api.spotify.com/v1/me/playlists' => Http::response(['id' => 'pl123'], 201),
        'api.spotify.com/v1/playlists/pl123/items*' => fn (Request $request) => $request->method() === 'GET'
            ? Http::response(['items' => array_map(fn ($uri) => ['item' => ['uri' => $uri]], $playlistUris), 'next' => null])
            : Http::response(['snapshot_id' => 's1']),
        'api.spotify.com/v1/playlists/pl123/images' => Http::response('', 202),
        'api.spotify.com/v1/playlists/pl123' => Http::response('', 200),
    ]);
}

function liveRelease(string $spotifyTrackId, string $date, ?int $genreId = null): Release
{
    $release = Release::factory()->complete()->create();
    $release->forceFill(['status' => ReleaseStatus::Live, 'release_date' => $date] + ($genreId ? ['genre_id' => $genreId] : []))->save();
    $release->tracks()->first()->forceFill(['spotify_track_id' => $spotifyTrackId])->save();

    return $release->fresh();
}

it('connects the Hova Spotify account through OAuth and keeps the token encrypted', function () {
    fakeSpotifyAccountApi();
    $admin = Admin::factory()->withRole(AdminRole::SuperAdmin)->withMfa()->create();

    $redirect = $this->actingAs($admin, 'admin')->get(route('admin.spotify.connect'));
    $redirect->assertRedirect();
    expect($redirect->headers->get('Location'))->toContain('accounts.spotify.com/authorize')->toContain('ugc-image-upload');

    $state = session('spotify_oauth_state');
    $this->get(route('admin.spotify.callback', ['code' => 'abc', 'state' => $state]))->assertRedirect();

    $account = app(SpotifyAccount::class);
    expect($account->isConnected())->toBeTrue()
        ->and($account->accountName())->toBe('Hova Music')
        ->and((string) app(Settings::class)->get('spotify_account_token'))->not->toContain('refresh-1');
});

it('rejects a callback with a wrong state and non super admins', function () {
    fakeSpotifyAccountApi();
    $finance = Admin::factory()->withRole(AdminRole::Finance)->withMfa()->create();
    $this->actingAs($finance, 'admin')->get(route('admin.spotify.connect'))->assertForbidden();

    $admin = Admin::factory()->withRole(AdminRole::SuperAdmin)->withMfa()->create();
    $this->actingAs($admin, 'admin')->get(route('admin.spotify.connect'));
    $this->get(route('admin.spotify.callback', ['code' => 'abc', 'state' => 'wrong']))->assertRedirect();

    expect(app(SpotifyAccount::class)->isConnected())->toBeFalse();
});

it('fills a playlist with the newest live tracks, newest first, limited per artist', function () {
    fakeSpotifyAccountApi(['spotify:track:old']);
    app(SpotifyAccount::class)->connect('code', 'https://example.test/cb');

    $older = liveRelease('trackA', '2026-10-01');
    $newer = liveRelease('trackB', '2026-11-01');
    $future = liveRelease('trackC', now()->addMonth()->toDateString());
    $draft = Release::factory()->complete()->create();
    $draft->tracks()->first()->forceFill(['spotify_track_id' => 'trackD'])->save();

    $playlist = LabelPlaylist::query()->create(['name' => 'Hova Yeni Çıkanlar', 'max_tracks' => 50, 'max_per_artist' => 2, 'auto_cover' => true, 'is_active' => true]);

    expect(app(LabelPlaylists::class)->sync($playlist))->toBeTrue();

    Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
        && str_ends_with($request->url(), '/playlists/pl123/items')
        && $request['uris'] === ['spotify:track:trackB', 'spotify:track:trackA']);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/playlists/pl123/images'));

    expect($playlist->fresh()->spotify_playlist_id)->toBe('pl123')
        ->and($playlist->fresh()->track_count)->toBe(2)
        ->and($playlist->fresh()->cover_key)->not->toBeNull();
});

it('does not rewrite a playlist that is already up to date', function () {
    fakeSpotifyAccountApi(['spotify:track:trackA']);
    app(SpotifyAccount::class)->connect('code', 'https://example.test/cb');
    liveRelease('trackA', '2026-10-01');
    $playlist = LabelPlaylist::query()->create(['name' => 'Hova', 'max_tracks' => 50, 'max_per_artist' => 2, 'auto_cover' => false, 'is_active' => true]);
    $playlist->forceFill(['spotify_playlist_id' => 'pl123'])->save();

    expect(app(LabelPlaylists::class)->sync($playlist))->toBeFalse();
    Http::assertNotSent(fn (Request $request) => $request->method() === 'PUT' && str_ends_with($request->url(), '/items'));
});

it('builds a cover small enough for Spotify', function () {
    $release = liveRelease('trackA', '2026-10-01');
    $playlist = new LabelPlaylist(['name' => 'Hova Rap Seçkisi']);

    $jpeg = app(LabelPlaylists::class)->cover($playlist, collect([$release]));

    expect(substr($jpeg, 0, 2))->toBe("\xFF\xD8")->and(strlen($jpeg))->toBeLessThan(256_000);
});

it('opens the Spotify admin pages for super admins only', function () {
    fakeSpotifyAccountApi();
    $admin = Admin::factory()->withRole(AdminRole::SuperAdmin)->withMfa()->create();
    LabelPlaylist::query()->create(['name' => 'Hova Yeni Çıkanlar', 'max_tracks' => 50, 'max_per_artist' => 2, 'auto_cover' => true, 'is_active' => true]);

    $this->actingAs($admin, 'admin')->get(SpotifySettings::getUrl())->assertOk()->assertSee(route('admin.spotify.callback'));
    $this->actingAs($admin, 'admin')->get(LabelPlaylistResource::getUrl('index'))->assertOk()->assertSee('Hova Yeni Çıkanlar');

    $finance = Admin::factory()->withRole(AdminRole::Finance)->withMfa()->create();
    $this->actingAs($finance, 'admin')->get(SpotifySettings::getUrl())->assertForbidden();
    $this->actingAs($finance, 'admin')->get(LabelPlaylistResource::getUrl('index'))->assertForbidden();
});
