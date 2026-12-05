@use('App\Support\Format')

<x-layouts.panel :title="__('splits.title')">
    <div class="hm-page-head">
        <h1 class="hm-h1">{{ __('splits.title') }}</h1>
        <p class="hm-muted m-0">{{ __('splits.intro') }}</p>
    </div>

    @error('split', 'split')
        <x-ui.alert tone="danger" :title="$message" />
    @enderror

    <section class="hm-card" aria-labelledby="davet-baslik">
        <div class="hm-card__head">
            <h2 id="davet-baslik" class="hm-h3">{{ __('splits.index.invites_title') }}</h2>
        </div>
        <div class="hm-card__body grid gap-4">
            @if (! auth()->user()->hasVerifiedEmail() && $invites->isNotEmpty())
                <x-ui.alert tone="warning" :title="__('splits.index.verify_first')" />
            @endif
            @forelse ($invites as $split)
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="m-0">{{ __('splits.index.from', ['name' => $split->owner?->name, 'track' => $split->track?->title, 'pct' => Format::percent((string) $split->share_pct)]) }}</p>
                    <div class="flex gap-2">
                        <form method="POST" action="{{ route('panel.splits.accept', $split) }}">
                            @csrf
                            <x-ui.button type="submit" size="s" variant="primary" icon="check">{{ __('splits.index.accept') }}</x-ui.button>
                        </form>
                        <form method="POST" action="{{ route('panel.splits.decline', $split) }}">
                            @csrf
                            <x-ui.button type="submit" size="s" variant="ghost" icon="x">{{ __('splits.index.decline') }}</x-ui.button>
                        </form>
                    </div>
                </div>
            @empty
                <p class="m-0 text-ink-muted">{{ __('splits.index.invites_empty') }}</p>
            @endforelse
        </div>
    </section>

    <section class="hm-card" aria-labelledby="alinan-baslik">
        <div class="hm-card__head">
            <h2 id="alinan-baslik" class="hm-h3">{{ __('splits.index.incoming_title') }}</h2>
        </div>
        <div class="hm-card__body grid gap-3">
            @forelse ($incoming as $split)
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <span>
                        <span class="font-medium">{{ $split->track?->title }}</span>
                        <span class="hm-muted">· {{ Format::percent((string) $split->share_pct) }} · {{ __('splits.index.from_short', ['name' => $split->owner?->name, 'release' => $split->track?->release?->title]) }}</span>
                    </span>
                    <form method="POST" action="{{ route('panel.splits.end', $split) }}" data-confirm="{{ __('splits.index.end_confirm') }}">
                        @csrf
                        <x-ui.button type="submit" size="s" variant="ghost" icon="log-out">{{ __('splits.index.leave') }}</x-ui.button>
                    </form>
                </div>
            @empty
                <p class="m-0 text-ink-muted">{{ __('splits.index.incoming_empty') }}</p>
            @endforelse
        </div>
    </section>

    <section class="hm-card" aria-labelledby="verilen-baslik">
        <div class="hm-card__head">
            <h2 id="verilen-baslik" class="hm-h3">{{ __('splits.index.outgoing_title') }}</h2>
        </div>
        <div class="hm-card__body grid gap-3">
            @forelse ($outgoing as $split)
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <span>
                        <a class="hm-link font-medium" href="{{ route('panel.releases.show', $split->track->release) }}">{{ $split->track?->title }}</a>
                        <span class="hm-muted">· {{ $split->recipient?->name ?? $split->email }} · {{ Format::percent((string) $split->share_pct) }}</span>
                        <span @class(['hm-badge', 'hm-badge--success' => $split->status === \App\Enums\SplitStatus::Accepted, 'hm-badge--info' => $split->status === \App\Enums\SplitStatus::Pending])>{{ $split->status->label() }}</span>
                    </span>
                    <form method="POST" action="{{ route('panel.splits.end', $split) }}" data-confirm="{{ __('splits.index.end_confirm') }}">
                        @csrf
                        <x-ui.button type="submit" size="s" variant="ghost" icon="x">{{ __('splits.index.end') }}</x-ui.button>
                    </form>
                </div>
            @empty
                <p class="m-0 text-ink-muted">{{ __('splits.index.outgoing_empty') }}</p>
            @endforelse
        </div>
    </section>
</x-layouts.panel>
