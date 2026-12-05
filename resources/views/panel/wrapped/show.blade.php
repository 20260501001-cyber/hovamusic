@use('App\Support\Format')

<x-layouts.panel :title="__('stats.wrapped.title', ['year' => $year])">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div class="hm-page-head">
            <p class="hm-eyebrow hm-eyebrow--dot">Hova Wrapped</p>
            <h1 class="hm-h1">{{ __('stats.wrapped.title', ['year' => $year]) }}</h1>
            @if ($summary)
                <p class="hm-muted m-0">{{ __('stats.wrapped.period', ['from' => $summary['first_month']->translatedFormat('F'), 'to' => $summary['last_month']->translatedFormat('F'), 'count' => $summary['months']]) }}</p>
            @endif
        </div>
        @if (count($years) > 1)
            <nav class="flex flex-wrap gap-2" aria-label="{{ __('stats.wrapped.years') }}">
                @foreach ($years as $option)
                    <a href="{{ route('panel.wrapped.show', $option) }}" @class(['hm-btn hm-btn--s', 'hm-btn--primary' => $option === $year, 'hm-btn--ghost' => $option !== $year]) @if ($option === $year) aria-current="page" @endif>{{ $option }}</a>
                @endforeach
            </nav>
        @endif
    </div>

    @if (! $summary)
        <x-ui.empty-state :title="__('stats.wrapped.empty_title')" icon="sparkles">{{ __('stats.wrapped.empty_body') }}</x-ui.empty-state>
    @else
        <div class="hm-wrap">
            <section class="hm-card hm-wrap__hero">
                <p class="hm-wrap__label">{{ __('stats.wrapped.total_streams') }}</p>
                <p class="hm-wrap__big">{{ number_format($summary['streams'], 0, ',', '.') }}</p>
                <dl class="hm-wrap__facts">
                    <div><dt>{{ __('stats.wrapped.earnings') }}</dt><dd>{{ Format::money($summary['revenue']) }}</dd></div>
                    <div><dt>{{ __('stats.wrapped.releases') }}</dt><dd>{{ $summary['releases'] }}</dd></div>
                    <div><dt>{{ __('stats.wrapped.platform_count') }}</dt><dd>{{ count($summary['platforms']) }}</dd></div>
                </dl>
                <p class="hm-field__help m-0">{{ __('stats.wrapped.earnings_private') }}</p>
            </section>

            @if ($summary['top_tracks'] !== [])
                <section class="hm-card" aria-labelledby="top-parcalar">
                    <div class="hm-card__head"><h2 id="top-parcalar" class="hm-h3">{{ __('stats.wrapped.top_tracks') }}</h2></div>
                    <ol class="hm-card__body hm-wrap__list">
                        @foreach ($summary['top_tracks'] as $i => $track)
                            <li>
                                <span class="hm-wrap__rank">{{ $i + 1 }}</span>
                                <span class="hm-wrap__name">{{ $track['title'] }}<small>{{ $track['artist'] }}</small></span>
                                <span class="hm-wrap__num">{{ number_format($track['streams'], 0, ',', '.') }}</span>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif

            <div class="grid gap-6 lg:grid-cols-2">
                <section class="hm-card" aria-labelledby="platformlar">
                    <div class="hm-card__head"><h2 id="platformlar" class="hm-h3">{{ __('stats.wrapped.platforms') }}</h2></div>
                    <ul class="hm-card__body hm-wrap__bars">
                        @foreach ($summary['platforms'] as $platform)
                            <li>
                                <span class="hm-wrap__bar-label"><span>{{ $platform['name'] }}</span><span>%{{ $platform['share'] }}</span></span>
                                <span class="hm-wrap__bar" aria-hidden="true"><span style="width: {{ max(2, $platform['share']) }}%"></span></span>
                            </li>
                        @endforeach
                    </ul>
                </section>

                @if ($summary['countries'] !== [])
                    <section class="hm-card" aria-labelledby="ulkeler">
                        <div class="hm-card__head"><h2 id="ulkeler" class="hm-h3">{{ __('stats.wrapped.countries') }}</h2></div>
                        <ol class="hm-card__body hm-wrap__list">
                            @foreach ($summary['countries'] as $i => $country)
                                <li>
                                    <span class="hm-wrap__rank">{{ $i + 1 }}</span>
                                    <span class="hm-wrap__name">{{ $country['name'] }}</span>
                                    <span class="hm-wrap__num">{{ number_format($country['streams'], 0, ',', '.') }}</span>
                                </li>
                            @endforeach
                        </ol>
                    </section>
                @endif
            </div>

            <section class="hm-card" aria-labelledby="paylas">
                <div class="hm-card__head">
                    <h2 id="paylas" class="hm-h3">{{ __('stats.wrapped.share_title') }}</h2>
                    <p class="hm-muted m-0 text-sm">{{ __('stats.wrapped.share_body') }}</p>
                </div>
                <div class="hm-card__body hm-wrap__share">
                    <img src="{{ route('panel.wrapped.image', $year) }}" alt="{{ __('stats.wrapped.image_alt', ['year' => $year]) }}" width="270" height="480" loading="lazy">
                    <div>
                        <x-ui.button :href="route('panel.wrapped.image', $year)" variant="primary" icon="download" download="hova-ozet-{{ $year }}.png">{{ __('stats.wrapped.download') }}</x-ui.button>
                    </div>
                </div>
            </section>
        </div>
    @endif
</x-layouts.panel>
