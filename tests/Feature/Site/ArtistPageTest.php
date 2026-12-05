<?php

use App\Domain\Spotify\SpotifyAlbum;
use App\Domain\Spotify\SpotifyCatalog;
use App\Enums\ReleaseStatus;
use App\Models\Artist;
use App\Models\Release;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('private'));

it('has no public page for an artist without public releases', function () {
    $release = Release::factory()->complete()->create();
    $artist = $release->artists()->first()->artist;

    $this->get(route('artist-page.show', $artist))->assertNotFound();
});

it('lists Hova releases and the rest of the Spotify discography', function () {
    $release = Release::factory()->complete()->create();
    $release->forceFill(['status' => ReleaseStatus::Live, 'release_date' => '2026-11-01', 'spotify_album_id' => 'hovaAlbum'])->save();
    $artist = Artist::query()->findOrFail($release->artists()->first()->artist_id);
    $artist->forceFill(['spotify_artist_id' => 'art1'])->save();

    app(SpotifyCatalog::class)->addArtistAlbums('art1', [
        new SpotifyAlbum('hovaAlbum', 'Hova Albümü', 'https://open.spotify.com/album/hovaAlbum', releaseDate: '2026-11-01', type: 'single'),
        new SpotifyAlbum('oldAlbum', 'Eski Albüm', 'https://open.spotify.com/album/oldAlbum', releaseDate: '2021-03-01', type: 'album'),
    ]);

    $this->get(route('artist-page.show', $artist))
        ->assertOk()
        ->assertSee($artist->name)
        ->assertSee($release->displayTitle())
        ->assertSee('Eski Albüm')
        ->assertDontSee('Hova Albümü');

    $this->get(route('release-page.show', $release))->assertOk()->assertSee(route('artist-page.show', $artist));
});
