<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Api\ApiPresenter;
use App\Domain\Artists\AppleMusicLinkParser;
use App\Domain\Spotify\SpotifyLinkParser;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Requests\Api\StoreArtistRequest;
use App\Models\Artist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sanatçı profilleri. API eklentisi olan kullanıcıda plan sanatçı limiti uygulanmaz.
 */
class ArtistController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->artists()->orderBy('name')->get()->map(fn (Artist $artist): array => ApiPresenter::artist($artist))->all()]);
    }

    public function show(Request $request, Artist $artist): JsonResponse
    {
        abort_unless($artist->user_id === $request->user()->id, 404);

        return response()->json(['data' => ApiPresenter::artist($artist)]);
    }

    public function store(StoreArtistRequest $request): JsonResponse
    {
        $user = $request->user();
        $spotify = $request->string('spotify')->trim()->toString();
        $apple = $request->string('apple')->trim()->toString();
        $spotifyId = $spotify !== '' ? SpotifyLinkParser::artistId($spotify) : null;
        $appleId = $apple !== '' ? AppleMusicLinkParser::artistId($apple) : null;

        if ($spotify !== '' && $spotifyId === null) {
            return AuthenticateApiKey::error('validation_failed', __('artist.spotify_link_invalid'), 422);
        }

        if ($apple !== '' && $appleId === null) {
            return AuthenticateApiKey::error('validation_failed', __('artist.apple_invalid'), 422);
        }

        if ($spotifyId !== null && ($duplicate = $user->artists()->where('spotify_artist_id', $spotifyId)->value('name')) !== null) {
            return AuthenticateApiKey::error('duplicate', __('artist.spotify_duplicate', ['name' => $duplicate]), 409);
        }

        $artist = new Artist([
            'name' => trim($request->string('name')->toString()),
            'spotify_artist_id' => $spotifyId,
            'spotify_url' => $spotifyId ? 'https://open.spotify.com/artist/'.$spotifyId : null,
            'create_new_spotify' => $spotifyId === null,
            'apple_music_id' => $appleId,
            'create_new_apple' => $appleId === null,
        ]);
        $artist->user()->associate($user);
        $artist->save();

        return response()->json(['data' => ApiPresenter::artist($artist)], 201);
    }
}
