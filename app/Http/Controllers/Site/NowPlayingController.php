<?php

namespace App\Http\Controllers\Site;

use App\Domain\Spotify\NowPlaying;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class NowPlayingController extends Controller
{
    public function __invoke(NowPlaying $nowPlaying): JsonResponse
    {
        return response()
            ->json(['playing' => $nowPlaying->current()])
            ->header('Cache-Control', 'public, max-age=20');
    }
}
