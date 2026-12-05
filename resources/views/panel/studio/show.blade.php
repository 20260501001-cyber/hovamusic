@use('App\Enums\AudioJobStatus')
@use('App\Enums\MediaStatus')

@php
    $working = $job->status->isWorking() || ($job->status === AudioJobStatus::Done && $job->result?->validation_status === MediaStatus::Pending)
        || ($job->status === AudioJobStatus::Draft && $job->stems->contains(fn ($stem) => $stem->media?->validation_status === MediaStatus::Pending))
        || ($justPaid && $job->status === AudioJobStatus::PreviewReady);
@endphp

<x-layouts.panel :title="$job->kind->label()">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="hm-page-head">
            <p class="hm-eyebrow"><a class="hm-link" href="{{ route('panel.studio.index') }}">{{ __('studio.show.back') }}</a></p>
            <h1 class="hm-h1">{{ $job->kind->label() }}</h1>
            @if ($job->track)<p class="m-0 text-ink-muted">{{ $job->track->title }}</p>@endif
            <div>@include('panel.studio.partials.status', ['status' => $job->status])</div>
        </div>
    </div>

    @if ($working)
        {{-- Sağlayıcı yanıtını beklerken sayfa kendini yeniler. --}}
        <div x-data x-init="setTimeout(() => window.location.reload(), 15000)"></div>
    @endif

    @error('studio')
        <x-ui.alert tone="danger" :title="$message" />
    @enderror

    @if ($job->status === AudioJobStatus::Failed)
        <x-ui.alert tone="danger" :title="__('studio.show.failed')">
            @if ($job->paid_at){{ __('studio.show.refund_note') }}@endif
        </x-ui.alert>
    @elseif ($justPaid && $job->status === AudioJobStatus::PreviewReady)
        <x-ui.alert tone="info" :title="__('studio.show.payment_pending')" />
    @elseif ($job->status === AudioJobStatus::Paid)
        <x-ui.alert tone="info" :title="__('studio.show.paid_working')" />
    @elseif (in_array($job->status, [AudioJobStatus::Queued, AudioJobStatus::Processing], true))
        <x-ui.alert tone="info" :title="__('studio.show.working')" />
    @endif

    @if ($job->status === AudioJobStatus::Draft)
        <section class="hm-card" aria-labelledby="kanal-baslik">
            <div class="hm-card__head">
                <h2 id="kanal-baslik" class="hm-h3">{{ __('studio.show.stems_title') }}</h2>
                <p class="hm-muted m-0 text-sm">{{ __('studio.show.stems_help') }}</p>
            </div>
            <div class="hm-card__body grid gap-4">
                @forelse ($job->stems as $stem)
                    <div class="grid gap-3 border-b border-line pb-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="hm-file__name">{{ $stem->media?->original_name }}</span>
                            @if ($stem->media?->validation_status === MediaStatus::Pending)
                                <span class="hm-badge hm-badge--info">{{ __('studio.show.stem_checking') }}</span>
                            @elseif ($stem->media?->validation_status === MediaStatus::Invalid)
                                <span class="hm-badge hm-badge--danger">{{ __('studio.show.stem_invalid') }}</span>
                            @endif
                        </div>
                        <div class="flex flex-wrap items-end gap-3">
                            <form method="POST" action="{{ route('panel.studio.stems.update', [$job, $stem->media]) }}" class="flex flex-wrap items-end gap-3">
                                @csrf
                                @method('PUT')
                                <x-ui.select name="instrument_group" :id="'g-'.$stem->id" :label="__('studio.show.stem_group')" :options="$groups" :selected="$stem->instrument_group" />
                                <x-ui.select name="presence" :id="'p-'.$stem->id" :label="__('studio.show.stem_presence')" :options="$presence" :selected="$stem->presence" />
                                <x-ui.button type="submit" size="s" icon="check">{{ __('studio.show.stem_save') }}</x-ui.button>
                            </form>
                            <form method="POST" action="{{ route('panel.studio.stems.destroy', [$job, $stem->media]) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" size="s" variant="ghost" icon="trash-2">{{ __('studio.show.stem_remove') }}</x-ui.button>
                            </form>
                        </div>
                    </div>
                @empty
                    <p class="m-0 text-ink-muted">{{ __('studio.show.stems_empty') }}</p>
                @endforelse

                <div class="hm-field"
                    x-data="hmAudioUploader({ startUrl: @js(route('panel.uploads.store')), job: @js($job->ulid), maxBytes: {{ $audioMax }}, messages: @js($uploadMessages) })"
                    x-on:dragover.prevent="dragging = true"
                    x-on:dragleave.prevent="dragging = false"
                    x-on:drop.prevent="dragging = false; pick($event.dataTransfer.files[0])">
                    <span class="hm-label">{{ __('studio.show.stem_upload') }}</span>

                    <div class="hm-file hm-file--processing" x-show="state === 'uploading' || state === 'retrying' || state === 'processing'" x-cloak>
                        <x-lucide-upload class="hm-file__icon hm-icon" width="20" height="20" aria-hidden="true" />
                        <div class="hm-file__body">
                            <div class="hm-file__row">
                                <span class="hm-file__name" x-text="fileName"></span>
                                <span class="hm-file__pct" x-text="progress + '%'"></span>
                            </div>
                            <div class="hm-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="progress" aria-label="{{ __('studio.show.stem_upload') }}">
                                <span class="hm-progress__bar" :style="'width: ' + progress + '%'"></span>
                            </div>
                            <p class="hm-file__meta" x-show="state === 'uploading'" x-text="sentText"></p>
                            <div x-show="state !== 'processing'">
                                <button type="button" class="hm-btn hm-btn--ghost hm-btn--s" x-on:click="cancel()">
                                    <x-lucide-circle-stop class="hm-icon" width="16" height="16" aria-hidden="true" />
                                    <span>{{ __('release.tracks.audio.cancel') }}</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="hm-file hm-file--invalid" role="alert" x-show="state === 'error'" x-cloak>
                        <x-lucide-file-x class="hm-file__icon hm-icon" width="20" height="20" aria-hidden="true" />
                        <div class="hm-file__body">
                            <span class="hm-file__name" x-text="fileName"></span>
                            <p class="hm-file__meta" x-text="error"></p>
                        </div>
                    </div>

                    <div class="hm-drop" x-show="state === 'idle' || state === 'error'">
                        <input id="stem-file" type="file" class="hm-drop__input" accept=".wav,.flac,audio/wav,audio/x-wav,audio/flac"
                            x-on:change="pick($event.target.files[0]); $event.target.value = ''" aria-describedby="stem-file-hint">
                        <label for="stem-file" class="hm-drop__zone" :class="dragging && 'border-accent-ink text-ink'">
                            <x-lucide-file-audio class="hm-icon" width="24" height="24" aria-hidden="true" />
                            <span class="hm-drop__title">{{ __('release.tracks.audio.drop_title') }}</span>
                            <span id="stem-file-hint" class="hm-drop__hint">{{ __('release.tracks.audio.hint', ['max' => $audioMaxText]) }}</span>
                        </label>
                    </div>
                </div>

                <form method="POST" action="{{ route('panel.studio.start', $job) }}">
                    @csrf
                    <x-ui.button type="submit" variant="primary" icon="wand-sparkles" :disabled="$job->stems->count() < 2">{{ __('studio.show.start') }}</x-ui.button>
                </form>
            </div>
        </section>
    @endif

    @if ($inputUrl || $previewUrl || $resultUrl)
        <section class="hm-card" aria-labelledby="dinle-baslik">
            <div class="hm-card__head">
                <h2 id="dinle-baslik" class="hm-h3">{{ $resultUrl ? __('studio.show.result') : __('studio.show.preview') }}</h2>
                @if ($previewUrl && ! $resultUrl)<p class="hm-muted m-0 text-sm">{{ __('studio.show.preview_help') }}</p>@endif
            </div>
            <div class="hm-card__body grid gap-4">
                @if ($inputUrl)
                    <div class="grid gap-1">
                        <span class="hm-label">{{ __('studio.show.original') }}</span>
                        <audio controls preload="none" src="{{ $inputUrl }}" class="w-full"></audio>
                    </div>
                @endif
                @if ($resultUrl)
                    <div class="grid gap-1">
                        <span class="hm-label">{{ __('studio.show.result') }}</span>
                        <audio controls preload="none" src="{{ $resultUrl }}" class="w-full"></audio>
                        @if ($job->result?->loudness_lufs !== null)<p class="hm-field__help m-0">{{ $job->result->loudnessSummary() }}</p>@endif
                    </div>
                @elseif ($previewUrl)
                    <div class="grid gap-1">
                        <span class="hm-label">{{ __('studio.show.preview') }}</span>
                        <audio controls preload="none" src="{{ $previewUrl }}" class="w-full"></audio>
                    </div>
                @endif

                @if ($job->status === AudioJobStatus::PreviewReady && ! $justPaid)
                    <form method="POST" action="{{ route('panel.studio.checkout', $job) }}" class="grid gap-2">
                        @csrf
                        <div>
                            <x-ui.button type="submit" variant="primary" icon="credit-card">{{ $price ? __('studio.show.pay_price', ['price' => $price]) : __('studio.show.pay') }}</x-ui.button>
                        </div>
                        <p class="hm-field__help m-0">{{ __('studio.show.pay_help') }}</p>
                    </form>
                @endif

                @if ($downloadUrl)
                    <div><x-ui.button :href="$downloadUrl" icon="download">{{ __('studio.show.download') }}</x-ui.button></div>
                @elseif ($job->status === AudioJobStatus::Done)
                    <p class="m-0 text-ink-muted" role="status">{{ __('studio.show.result_analyzing') }}</p>
                @endif
            </div>
        </section>
    @endif

    @if ($job->status === AudioJobStatus::Done && $downloadUrl)
        <section class="hm-card" aria-labelledby="uygula-baslik">
            <div class="hm-card__head">
                <h2 id="uygula-baslik" class="hm-h3">{{ __('studio.show.apply_title') }}</h2>
                <p class="hm-muted m-0 text-sm">{{ __('studio.show.apply_help') }}</p>
            </div>
            <div class="hm-card__body">
                @if ($job->applied_at)
                    <p class="m-0">{{ __('studio.show.applied') }}</p>
                @elseif ($applicableTracks->isEmpty())
                    <p class="m-0 text-ink-muted">{{ __('studio.show.no_apply_tracks') }}</p>
                @else
                    <form method="POST" action="{{ route('panel.studio.apply', $job) }}" class="flex flex-wrap items-end gap-3">
                        @csrf
                        <x-ui.select name="track" id="apply-track" :label="__('studio.index.track')" :selected="$job->track?->ulid"
                            :options="$applicableTracks->mapWithKeys(fn ($t) => [$t->ulid => $t->title.' — '.($t->release->title ?? '')])->all()" />
                        <x-ui.button type="submit" variant="primary" icon="replace">{{ __('studio.show.apply') }}</x-ui.button>
                    </form>
                @endif
            </div>
        </section>
    @endif
</x-layouts.panel>
