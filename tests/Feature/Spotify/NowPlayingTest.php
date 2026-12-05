<?php

use App\Domain\Spotify\SpotifyAccount;
use App\Support\Settings;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['services.spotify.client_id' => 'cid', 'services.spotify.client_secret' => 'secret']);
    app()->forgetInstance(SpotifyAccount::class);
    Http::fake([
        'accounts.spotify.com/api/token' => Http::response(['access_token' => 't', 'refresh_token' => 'r', 'expires_in' => 3600]),
        'api.spotify.com/v1/me' => Http::response(['id' => 'hova', 'display_name' => 'Hova']),
        'api.spotify.com/v1/me/player/currently-playing' => Http::response([
            'is_playing' => true,
            'item' => ['type' => 'track', 'id' => 'tr1', 'name' => 'Gece', 'artists' => [['name' => 'Mavi']], 'external_urls' => ['spotify' => 'https://open.spotify.com/track/tr1'], 'album' => ['images' => [['url' => 'https://i.scdn.co/image/a']]]],
        ]),
    ]);
});

it('stays hidden until the admin turns it on', function () {
    app(SpotifyAccount::class)->connect('code', 'https://example.test/cb');

    $this->getJson(route('now-playing'))->assertOk()->assertJson(['playing' => null]);
    $this->get(route('home'))->assertOk()->assertDontSee('data-now-playing', false);
});

it('shows what the Hova account is playing', function () {
    app(SpotifyAccount::class)->connect('code', 'https://example.test/cb');
    app(Settings::class)->put(['spotify_now_playing' => '1']);

    $this->getJson(route('now-playing'))->assertOk()->assertJsonPath('playing.name', 'Gece')->assertJsonPath('playing.artists', 'Mavi')->assertJsonPath('playing.hova', false);
    $this->get(route('home'))->assertOk()->assertSee('data-now-playing', false);
});
