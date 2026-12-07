<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Api\ApiPresenter;
use App\Domain\Media\ChunkedUploads;
use App\Domain\Media\OffsetMismatch;
use App\Domain\Media\UploadRejected;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Requests\Api\StartAudioUploadRequest;
use App\Models\Track;
use App\Models\UploadSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Ses dosyası, panelle aynı devam ettirilebilir parçalı yüklemeyle gelir: oturum
 * açılır, dosya "Upload-Offset" başlığıyla en fazla 8 MB'lık parçalar hâlinde
 * gönderilir. Son parçadan sonra dosya kontrol edilip parçaya bağlanır.
 */
class UploadController extends Controller
{
    public function __construct(private readonly ChunkedUploads $uploads) {}

    public function store(StartAudioUploadRequest $request, Track $track): JsonResponse
    {
        $release = $track->release;
        abort_if($release === null, 404);
        Gate::authorize('view', $release);

        if (! $release->isEditable() || ! $request->user()->can('update', $release)) {
            return AuthenticateApiKey::error('not_editable', __('api.errors.not_editable', ['status' => $release->status->label()]), 409);
        }

        try {
            $session = $this->uploads->start(
                $request->user(),
                $track,
                $request->string('name')->toString(),
                $request->integer('size'),
                $request->string('fingerprint')->toString() ?: $request->string('name')->toString().':'.$request->integer('size'),
            );
        } catch (UploadRejected $rejected) {
            return AuthenticateApiKey::error('upload_rejected', $rejected->getMessage(), 422);
        }

        return response()->json(['data' => ApiPresenter::upload($session)], $session->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, UploadSession $upload): JsonResponse
    {
        abort_unless($upload->user_id === $request->user()->id, 404);

        return response()->json(['data' => ApiPresenter::upload($upload->load('mediaFile'))]);
    }

    public function update(Request $request, UploadSession $upload): JsonResponse
    {
        abort_unless($upload->user_id === $request->user()->id && $upload->track_id !== null, 404);
        $upload->loadMissing('track.release');

        if (! $upload->track?->release?->isEditable()) {
            return AuthenticateApiKey::error('not_editable', __('api.errors.not_editable', ['status' => (string) $upload->track?->release?->status->label()]), 409);
        }

        $offset = $request->header('Upload-Offset');

        if (! is_string($offset) || ! ctype_digit($offset)) {
            return AuthenticateApiKey::error('bad_chunk', __('media.upload.bad_chunk'), 422);
        }

        try {
            $session = $this->uploads->append($upload, (int) $offset, $request->getContent(true));
        } catch (OffsetMismatch $mismatch) {
            return response()->json(['error' => ['code' => 'offset_mismatch', 'message' => __('api.errors.offset_mismatch'), 'offset' => $mismatch->received]], 409);
        } catch (UploadRejected $rejected) {
            return AuthenticateApiKey::error('upload_rejected', $rejected->getMessage(), 422);
        }

        return response()->json(['data' => ApiPresenter::upload($session->load('mediaFile'))]);
    }
}
