<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Api\ApiPresenter;
use App\Domain\Api\ReleaseEditor;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Requests\Api\UpdateTrackRequest;
use App\Models\Release;
use App\Models\Track;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TrackController extends Controller
{
    public const MAX_TRACKS = 50;

    public function store(UpdateTrackRequest $request, Release $release, ReleaseEditor $editor): JsonResponse
    {
        if (($locked = $this->ensureEditable($request, $release)) !== null) {
            return $locked;
        }

        if ($release->tracks()->count() >= self::MAX_TRACKS) {
            return AuthenticateApiKey::error('too_many_tracks', __('api.errors.too_many_tracks', ['max' => self::MAX_TRACKS]), 422);
        }

        $track = $editor->addTrack($release);
        $errors = $editor->updateTrack($track, $request->user(), $request->validated());

        return response()->json(['data' => ApiPresenter::track($track->refresh()), 'warnings' => (object) $errors], 201);
    }

    public function update(UpdateTrackRequest $request, Track $track, ReleaseEditor $editor): JsonResponse
    {
        if (($locked = $this->ensureEditable($request, $track->release)) !== null) {
            return $locked;
        }

        $errors = $editor->updateTrack($track, $request->user(), $request->validated());

        return response()->json(['data' => ApiPresenter::track($track->refresh()), 'warnings' => (object) $errors]);
    }

    public function destroy(Request $request, Track $track, ReleaseEditor $editor): JsonResponse
    {
        if (($locked = $this->ensureEditable($request, $track->release)) !== null) {
            return $locked;
        }

        $editor->deleteTrack($track);

        return response()->json(null, 204);
    }

    private function ensureEditable(Request $request, ?Release $release): ?JsonResponse
    {
        abort_if($release === null, 404);
        Gate::authorize('view', $release);

        if (! $release->isEditable() || ! $request->user()->can('update', $release)) {
            return AuthenticateApiKey::error('not_editable', __('api.errors.not_editable', ['status' => $release->status->label()]), 409);
        }

        return null;
    }
}
