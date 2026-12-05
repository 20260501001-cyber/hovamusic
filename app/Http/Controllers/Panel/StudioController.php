<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Media\MediaUrl;
use App\Domain\Studio\StudioFailed;
use App\Domain\Studio\StudioJobs;
use App\Enums\AudioJobKind;
use App\Enums\AudioJobStatus;
use App\Enums\MediaStatus;
use App\Http\Controllers\Controller;
use App\Models\AudioJob;
use App\Models\AudioJobStem;
use App\Models\MediaFile;
use App\Models\Track;
use App\Support\Format;
use App\Support\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Livewire;

/**
 * Stüdyo: temel/yapay zekâ mastering ve yapay zekâ mix işleri.
 */
class StudioController extends Controller
{
    public function index(Request $request, StudioJobs $studio): View
    {
        $user = $request->user();
        Livewire::forceAssetInjection();

        return view('panel.studio.index', [
            'jobs' => AudioJob::query()->where('user_id', $user->id)->with('track.release')->latest('id')->paginate(20),
            'tracks' => $this->masterableTracks($request),
            'selectedTrack' => $request->query('parca'),
            'styles' => $this->options(StudioJobs::STYLES, 'studio.styles'),
            'loudness' => $this->options(StudioJobs::LOUDNESS, 'studio.loudness'),
            'aiMaster' => $studio->aiAvailable(AudioJobKind::MasterAi),
            'aiMix' => $studio->aiAvailable(AudioJobKind::MixAi),
            'masterPrice' => $studio->price(AudioJobKind::MasterAi),
            'mixPrice' => $studio->price(AudioJobKind::MixAi),
        ]);
    }

    public function master(Request $request, StudioJobs $studio): RedirectResponse
    {
        $data = $request->validate([
            'track' => ['required', 'string', 'size:26'],
            'kind' => ['required', Rule::in([AudioJobKind::MasterBasic->value, AudioJobKind::MasterAi->value])],
            'style' => ['nullable', Rule::in(StudioJobs::STYLES)],
            'loudness' => ['nullable', Rule::in(StudioJobs::LOUDNESS)],
        ]);

        $track = Track::query()->where('ulid', $data['track'])->with(['release', 'audio'])->first();

        abort_if($track === null || $track->release?->user_id !== $request->user()->id, 404);

        try {
            $job = $studio->master($request->user(), $track, AudioJobKind::from($data['kind']), $data['style'] ?? null, $data['loudness'] ?? null);
        } catch (StudioFailed $e) {
            return back()->withErrors(['studio' => $e->getMessage()]);
        }

        return redirect()->route('panel.studio.show', $job)->with('flash', __('studio.flash.queued'));
    }

    public function mix(Request $request, StudioJobs $studio): RedirectResponse
    {
        $data = $request->validate([
            'style' => ['nullable', Rule::in(StudioJobs::STYLES)],
            'loudness' => ['nullable', Rule::in(StudioJobs::LOUDNESS)],
        ]);

        try {
            $job = $studio->createMix($request->user(), $data['style'] ?? null, $data['loudness'] ?? null);
        } catch (StudioFailed $e) {
            return back()->withErrors(['studio' => $e->getMessage()]);
        }

        return redirect()->route('panel.studio.show', $job);
    }

    public function show(Request $request, AudioJob $job, StudioJobs $studio, Settings $settings): View
    {
        $this->authorizeJob($request, $job);
        $job->load(['track.release', 'input', 'preview', 'result', 'stems.media']);

        // Stüdyo sayfalarında Livewire bileşeni yok; Alpine (yükleyici, otomatik yenileme) için.
        Livewire::forceAssetInjection();

        return view('panel.studio.show', [
            'job' => $job,
            'inputUrl' => $this->playable($job->input),
            'previewUrl' => $this->playable($job->preview),
            'resultUrl' => $this->playable($job->result),
            'downloadUrl' => $job->result?->validation_status === MediaStatus::Valid ? MediaUrl::temporary($job->result, download: true) : null,
            'price' => $studio->price($job->kind),
            'applicableTracks' => $job->status === AudioJobStatus::Done ? $this->masterableTracks($request, editableOnly: true) : collect(),
            'groups' => collect(AudioJobStem::GROUPS)->mapWithKeys(fn (string $g): array => [$g => __('studio.groups.'.$g)])->all(),
            'presence' => collect(AudioJobStem::PRESENCE)->mapWithKeys(fn (string $p): array => [$p => __('studio.presence.'.$p)])->all(),
            'audioMax' => $settings->audioMaxBytes(),
            'audioMaxText' => Format::bytes($settings->audioMaxBytes()),
            'uploadMessages' => [
                'extension' => __('media.audio.extension'),
                'no_extension' => __('media.no_extension'),
                'empty' => __('media.audio.empty'),
                'too_large' => __('media.audio.too_large'),
                'not_audio' => __('media.audio.not_audio'),
                'failed' => __('media.upload.failed'),
                'uploading_meta' => __('release.tracks.audio.uploading_meta'),
            ],
            'justPaid' => $request->boolean('odeme'),
        ]);
    }

    public function updateStem(Request $request, AudioJob $job, MediaFile $media): RedirectResponse
    {
        $stem = $this->draftStem($request, $job, $media);

        $data = $request->validate([
            'instrument_group' => ['required', Rule::in(AudioJobStem::GROUPS)],
            'presence' => ['required', Rule::in(AudioJobStem::PRESENCE)],
        ]);

        $stem->update($data);

        return back()->with('flash', __('studio.flash.stem_saved'));
    }

    public function destroyStem(Request $request, AudioJob $job, MediaFile $media): RedirectResponse
    {
        $stem = $this->draftStem($request, $job, $media);

        $stem->delete();
        $media->deleteWithFile();

        return back()->with('flash', __('studio.flash.stem_removed'));
    }

    public function start(Request $request, AudioJob $job, StudioJobs $studio): RedirectResponse
    {
        $this->authorizeJob($request, $job);

        try {
            $studio->startMix($job);
        } catch (StudioFailed $e) {
            return back()->withErrors(['studio' => $e->getMessage()]);
        }

        return back()->with('flash', __('studio.flash.queued'));
    }

    public function checkout(Request $request, AudioJob $job, StudioJobs $studio): RedirectResponse
    {
        $this->authorizeJob($request, $job);

        try {
            return redirect()->away($studio->checkoutUrl($job, $request->user()));
        } catch (StudioFailed $e) {
            return back()->withErrors(['studio' => $e->getMessage()]);
        }
    }

    public function apply(Request $request, AudioJob $job, StudioJobs $studio): RedirectResponse
    {
        $this->authorizeJob($request, $job);
        $data = $request->validate(['track' => ['required', 'string', 'size:26']]);
        $track = Track::query()->where('ulid', $data['track'])->with('release')->first();

        abort_if($track === null, 404);

        try {
            $studio->apply($job, $track);
        } catch (StudioFailed $e) {
            return back()->withErrors(['studio' => $e->getMessage()]);
        }

        return redirect()->route('panel.releases.edit', ['release' => $track->release->ulid, 'step' => 4])->with('flash', __('studio.flash.applied'));
    }

    /**
     * Kullanıcının ses dosyası geçerli parçaları; uygulama için yalnızca düzenlenebilir yayınlar.
     *
     * @return Collection<int, Track>
     */
    private function masterableTracks(Request $request, bool $editableOnly = false): Collection
    {
        return Track::query()
            ->whereHas('release', fn ($query) => $query->where('user_id', $request->user()->id))
            ->with(['release', 'audio'])
            ->latest('id')
            ->limit(200)
            ->get()
            ->filter(fn (Track $track): bool => $editableOnly
                ? $track->release->isEditable()
                : $track->audio?->validation_status === MediaStatus::Valid)
            ->values();
    }

    private function playable(?MediaFile $media): ?string
    {
        return $media !== null && $media->validation_status === MediaStatus::Valid ? MediaUrl::temporary($media) : null;
    }

    /**
     * @param  list<string>  $values
     * @return array<string, string>
     */
    private function options(array $values, string $prefix): array
    {
        return collect($values)->mapWithKeys(fn (string $value): array => [$value => __($prefix.'.'.$value)])->all();
    }

    private function authorizeJob(Request $request, AudioJob $job): void
    {
        abort_unless($job->user_id === $request->user()->id, 404);
    }

    /**
     * Kanal adreste dosyanın ulid'iyle anılır; taslak işe ait olmalı.
     */
    private function draftStem(Request $request, AudioJob $job, MediaFile $media): AudioJobStem
    {
        $this->authorizeJob($request, $job);
        abort_unless($job->status === AudioJobStatus::Draft, 404);

        return $job->stems()->where('media_file_id', $media->id)->firstOrFail();
    }
}
