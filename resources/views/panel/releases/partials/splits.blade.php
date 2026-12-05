{{-- Gelir paylaşımı: parça bazında, yalnızca yayın sahibine. --}}
@use('App\Enums\SplitStatus')
@use('App\Support\Format')

<section class="hm-card" aria-labelledby="paylasim-baslik">
    <div class="hm-card__head">
        <h2 id="paylasim-baslik" class="hm-h3">{{ __('splits.form.title') }}</h2>
        <p class="hm-muted m-0 text-sm">{{ __('splits.form.help') }}</p>
    </div>
    <div class="hm-card__body grid gap-5">
        @error('split', 'split')
            <x-ui.alert tone="danger" :title="$message" />
        @enderror

        @foreach ($release->tracks as $track)
            @continue($track->splits->isEmpty())
            @php($left = $track->splits->reduce(fn ($sum, $split) => $sum->minus((string) $split->share_pct), \Brick\Math\BigDecimal::of(100)))
            <div class="grid gap-2">
                <p class="m-0 font-medium">{{ $track->title }} <span class="hm-muted text-sm">· {{ __('splits.form.left', ['pct' => Format::percent($left)]) }}</span></p>
                <ul class="m-0 grid list-none gap-2 p-0">
                    @foreach ($track->splits as $split)
                        <li class="flex flex-wrap items-center justify-between gap-2">
                            <span>
                                {{ $split->recipient?->name ?? $split->email }}
                                <span class="hm-muted">· {{ Format::percent((string) $split->share_pct) }}</span>
                                <span @class(['hm-badge', 'hm-badge--success' => $split->status === SplitStatus::Accepted, 'hm-badge--info' => $split->status === SplitStatus::Pending])>{{ $split->status->label() }}</span>
                            </span>
                            <form method="POST" action="{{ route('panel.splits.end', $split) }}" data-confirm="{{ __('splits.index.end_confirm') }}">
                                @csrf
                                <x-ui.button type="submit" size="s" variant="ghost" icon="x">{{ __('splits.index.end') }}</x-ui.button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach

        <form method="POST" action="{{ route('panel.splits.store') }}" class="hm-form-grid hm-form-grid--2">
            @csrf
            <x-ui.select name="track" id="split-track" :label="__('splits.form.track')" bag="split"
                :options="$release->tracks->mapWithKeys(fn ($t) => [$t->ulid => Format::position($t->position).' · '.$t->title])->all()" />
            <x-ui.field name="email" id="split-email" type="email" :label="__('splits.form.email')" bag="split" autocomplete="off" required />
            <x-ui.field name="share_pct" id="split-share" type="number" step="0.01" min="0.01" max="100" :label="__('splits.form.share')" bag="split" required />
            <div class="flex items-end">
                <x-ui.button type="submit" variant="primary" icon="split">{{ __('splits.form.submit') }}</x-ui.button>
            </div>
        </form>
    </div>
</section>
