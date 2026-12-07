<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Api\ApiPresenter;
use App\Domain\Api\ReleaseEditor;
use App\Domain\Media\CoverProcessor;
use App\Domain\Media\CoverRejected;
use App\Domain\Releases\ReleaseSubmission;
use App\Domain\Releases\ReleaseValidator;
use App\Domain\Releases\SubmissionFailed;
use App\Enums\ReleaseStatus;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Requests\Api\SubmitReleaseRequest;
use App\Http\Requests\Api\UpdateReleaseRequest;
use App\Http\Requests\Api\UploadCoverRequest;
use App\Models\Release;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReleaseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', 'string', 'in:'.implode(',', array_map(fn (ReleaseStatus $s): string => $s->value, ReleaseStatus::cases()))],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = Release::query()
            ->where('user_id', $request->user()->id)
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->latest('id')
            ->paginate($request->integer('per_page', 25));

        return response()->json([
            'data' => $page->getCollection()->map(fn (Release $release): array => ApiPresenter::release($release, withTracks: false))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function store(UpdateReleaseRequest $request, ReleaseEditor $editor): JsonResponse
    {
        $release = $editor->create($request->user());
        $errors = $editor->updateRelease($release, $request->user(), $request->validated());

        return response()->json(['data' => ApiPresenter::release($release->refresh()), 'warnings' => (object) $errors], 201);
    }

    public function show(Request $request, Release $release): JsonResponse
    {
        Gate::authorize('view', $release);

        return response()->json(['data' => ApiPresenter::release($release)]);
    }

    public function update(UpdateReleaseRequest $request, Release $release, ReleaseEditor $editor): JsonResponse
    {
        if (($locked = $this->ensureEditable($request, $release)) !== null) {
            return $locked;
        }

        $errors = $editor->updateRelease($release, $request->user(), $request->validated());

        return response()->json(['data' => ApiPresenter::release($release->refresh()), 'warnings' => (object) $errors]);
    }

    public function destroy(Request $request, Release $release): JsonResponse
    {
        Gate::authorize('view', $release);

        if ($release->status !== ReleaseStatus::Draft || ! $request->user()->can('delete', $release)) {
            return AuthenticateApiKey::error('not_deletable', __('api.errors.not_deletable'), 409);
        }

        $release->delete();

        return response()->json(null, 204);
    }

    public function cover(UploadCoverRequest $request, Release $release, CoverProcessor $covers): JsonResponse
    {
        if (($locked = $this->ensureEditable($request, $release)) !== null) {
            return $locked;
        }

        $file = $request->file('file');

        try {
            $media = $covers->store($request->user(), (string) $file->getRealPath(), $file->getClientOriginalName());
        } catch (CoverRejected $rejected) {
            return response()->json(['error' => ['code' => 'cover_rejected', 'message' => __('api.errors.cover_rejected'), 'details' => $rejected->errors]], 422);
        }

        $previous = $release->cover;
        $release->forceFill(['cover_media_id' => $media->id])->save();

        if ($previous && ! Release::withTrashed()->where('cover_media_id', $previous->id)->exists()) {
            $previous->deleteWithFile();
        }

        return response()->json(['data' => ApiPresenter::media($media)]);
    }

    public function validation(Request $request, Release $release, ReleaseValidator $validator): JsonResponse
    {
        Gate::authorize('view', $release);
        $errors = $validator->validate($release);

        return response()->json(['data' => ['ready' => $errors === [], 'errors' => (object) $errors]]);
    }

    public function submit(SubmitReleaseRequest $request, Release $release, ReleaseSubmission $submission): JsonResponse
    {
        Gate::authorize('update', $release);

        try {
            $release = $submission->submit($release, $request->user(), (array) $request->input('declarations'), viaApi: true);
        } catch (SubmissionFailed $failed) {
            return response()->json(['error' => ['code' => 'submission_failed', 'message' => __('api.errors.submission_failed'), 'details' => $failed->errors]], 422);
        }

        return response()->json(['data' => ApiPresenter::release($release->refresh())]);
    }

    private function ensureEditable(Request $request, Release $release): ?JsonResponse
    {
        Gate::authorize('view', $release);

        if (! $release->isEditable() || ! $request->user()->can('update', $release)) {
            return AuthenticateApiKey::error('not_editable', __('api.errors.not_editable', ['status' => $release->status->label()]), 409);
        }

        return null;
    }
}
