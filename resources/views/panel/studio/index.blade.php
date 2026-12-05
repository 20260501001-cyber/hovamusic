@use('App\Enums\AudioJobKind')
@use('App\Support\Format')

<x-layouts.panel :title="__('studio.title')">
    <div class="hm-page-head">
        <h1 class="hm-h1">{{ __('studio.title') }}</h1>
        <p class="hm-muted m-0">{{ __('studio.intro') }}</p>
    </div>

    @error('studio')
        <x-ui.alert tone="danger" :title="$message" />
    @enderror

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="hm-card" aria-labelledby="master-baslik">
            <div class="hm-card__head">
                <h2 id="master-baslik" class="hm-h3">{{ __('studio.index.master_title') }}</h2>
                <p class="hm-muted m-0 text-sm">{{ __('studio.index.master_body') }}</p>
            </div>
            <div class="hm-card__body">
                @if ($tracks->isEmpty())
                    <p class="m-0 text-ink-muted">{{ __('studio.index.no_tracks') }}</p>
                @else
                    <form method="POST" action="{{ route('panel.studio.master') }}" class="grid gap-4" x-data="{ kind: @js(old('kind', AudioJobKind::MasterBasic->value)) }">
                        @csrf
                        <x-ui.select name="track" :label="__('studio.index.track')" :selected="$selectedTrack"
                            :options="$tracks->mapWithKeys(fn ($t) => [$t->ulid => $t->title.' — '.($t->release->title ?? '')])->all()" />

                        <fieldset class="hm-fieldset">
                            <legend class="hm-label">{{ __('studio.index.kind') }}</legend>
                            <x-ui.choice name="kind" :value="AudioJobKind::MasterBasic->value" :title="AudioJobKind::MasterBasic->label()"
                                :description="__('studio.index.basic_help')" :checked="true" x-model="kind" />
                            <x-ui.choice name="kind" :value="AudioJobKind::MasterAi->value" :title="AudioJobKind::MasterAi->label()"
                                :description="! $aiMaster ? __('studio.index.ai_off') : ($masterPrice ? __('studio.index.ai_help', ['price' => $masterPrice]) : __('studio.index.ai_help_no_price'))"
                                x-model="kind" :disabled="! $aiMaster" />
                        </fieldset>

                        @if ($aiMaster)
                            <div class="hm-form-grid hm-form-grid--2" x-show="kind === @js(AudioJobKind::MasterAi->value)" x-cloak>
                                <x-ui.select name="style" :label="__('studio.index.style')" :options="$styles" selected="POP" />
                                <x-ui.select name="loudness" :label="__('studio.index.loudness')" :options="$loudness" selected="MEDIUM" />
                            </div>
                        @endif

                        <div>
                            <x-ui.button type="submit" variant="primary" icon="sliders-horizontal">{{ __('studio.index.start_master') }}</x-ui.button>
                        </div>
                    </form>
                @endif
            </div>
        </section>

        <section class="hm-card" aria-labelledby="mix-baslik">
            <div class="hm-card__head">
                <h2 id="mix-baslik" class="hm-h3">{{ __('studio.index.mix_title') }}</h2>
                <p class="hm-muted m-0 text-sm">{{ $mixPrice ? __('studio.index.mix_body', ['price' => $mixPrice]) : __('studio.index.mix_body_no_price') }}</p>
            </div>
            <div class="hm-card__body">
                @if ($aiMix)
                    <form method="POST" action="{{ route('panel.studio.mix') }}" class="grid gap-4">
                        @csrf
                        <div class="hm-form-grid hm-form-grid--2">
                            <x-ui.select name="style" id="mix-style" :label="__('studio.index.style')" :options="$styles" selected="POP" />
                            <x-ui.select name="loudness" id="mix-loudness" :label="__('studio.index.loudness')" :options="$loudness" selected="MEDIUM" />
                        </div>
                        <div>
                            <x-ui.button type="submit" variant="primary" icon="layers">{{ __('studio.index.start_mix') }}</x-ui.button>
                        </div>
                    </form>
                @else
                    <p class="m-0 text-ink-muted">{{ __('studio.index.mix_off') }}</p>
                @endif
            </div>
        </section>
    </div>

    <section class="grid gap-3" aria-labelledby="isler-baslik">
        <h2 id="isler-baslik" class="hm-h3">{{ __('studio.index.jobs_title') }}</h2>
        @if ($jobs->isEmpty())
            <x-ui.empty-state :title="__('studio.index.jobs_empty')" icon="audio-lines" />
        @else
            <div class="hm-card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="hm-table">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('studio.index.col_date') }}</th>
                                <th scope="col">{{ __('studio.index.col_kind') }}</th>
                                <th scope="col">{{ __('studio.index.col_track') }}</th>
                                <th scope="col">{{ __('studio.index.col_status') }}</th>
                                <th scope="col"><span class="hm-sr">{{ __('studio.index.open') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($jobs as $job)
                                <tr>
                                    <td>{{ Format::shortDate($job->created_at?->timezone(config('hova.display_timezone'))) }}</td>
                                    <td>{{ $job->kind->label() }}</td>
                                    <td>{{ $job->track?->title ?? '—' }}</td>
                                    <td>@include('panel.studio.partials.status', ['status' => $job->status])</td>
                                    <td class="text-right"><a class="hm-link" href="{{ route('panel.studio.show', $job) }}">{{ __('studio.index.open') }}</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            {{ $jobs->links() }}
        @endif
    </section>
</x-layouts.panel>
