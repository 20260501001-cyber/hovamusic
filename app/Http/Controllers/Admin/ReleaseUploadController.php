<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Media\ChunkedUploads;
use App\Domain\Media\OffsetMismatch;
use App\Domain\Media\UploadRejected;
use App\Enums\UploadStatus;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Track;
use App\Models\UploadSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Admin'in kullanıcı adına hazırladığı yayınlara ses dosyası yüklemesi. Paneldeki
 * parça parça yükleme ile aynı protokol; yükleme oturumu yayın sahibi adına açılır.
 * Yalnızca admin'in hazırladığı, henüz onaylanmamış yayınlarda çalışır.
 */
class ReleaseUploadController extends Controller
{
    public function __construct(private readonly ChunkedUploads $uploads) {}

    public function store(Request $request): JsonResponse
    {
        $this->reviewer($request);
        $data = $request->validate([
            'track' => ['required', 'string', 'size:26'],
            'name' => ['required', 'string', 'max:255'],
            'size' => ['required', 'integer', 'min:1'],
            'fingerprint' => ['required', 'string', 'max:128'],
        ]);

        $track = Track::query()->with('release.user')->where('ulid', $data['track'])->first();
        abort_unless($track !== null && $track->release->isAdminDraft(), 404);

        try {
            $session = $this->uploads->start($track->release->user, $track, $data['name'], (int) $data['size'], $data['fingerprint']);
        } catch (UploadRejected $rejected) {
            return response()->json(['message' => $rejected->getMessage()], 422);
        }

        return response()->json($this->state($session), $session->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, UploadSession $upload): JsonResponse
    {
        $this->allowed($request, $upload);

        return response()->json($this->state($upload));
    }

    public function update(Request $request, UploadSession $upload): JsonResponse
    {
        $this->allowed($request, $upload);
        $offset = $request->header('Upload-Offset');

        if (! is_string($offset) || ! ctype_digit($offset)) {
            return response()->json(['message' => __('media.upload.bad_chunk')], 422);
        }

        try {
            $session = $this->uploads->append($upload, (int) $offset, $request->getContent(true));
        } catch (OffsetMismatch $mismatch) {
            return response()->json(['offset' => $mismatch->received, 'complete' => false], 409);
        } catch (UploadRejected $rejected) {
            return response()->json(['message' => $rejected->getMessage()], 422);
        }

        return response()->json($this->state($session));
    }

    public function destroy(Request $request, UploadSession $upload): Response
    {
        $this->allowed($request, $upload);

        if ($upload->status === UploadStatus::Uploading) {
            $this->uploads->cancel($upload);
        }

        return response()->noContent();
    }

    private function reviewer(Request $request): void
    {
        $admin = $request->user('admin');
        abort_unless($admin instanceof Admin && $admin->isReviewer(), 403);
    }

    private function allowed(Request $request, UploadSession $upload): void
    {
        $this->reviewer($request);
        $upload->loadMissing('track.release');
        abort_unless($upload->track !== null && $upload->track->release->isAdminDraft() && $upload->user_id === $upload->track->release->user_id, 404);
    }

    /**
     * @return array<string, mixed>
     */
    private function state(UploadSession $session): array
    {
        return [
            'id' => $session->ulid,
            'url' => route('admin.release-uploads.update', $session),
            'offset' => $session->received_bytes,
            'size' => $session->total_size,
            'chunk_size' => ChunkedUploads::CHUNK_SIZE,
            'complete' => $session->status === UploadStatus::Completed,
            'status' => $session->status->value,
        ];
    }
}
