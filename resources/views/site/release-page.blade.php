@use('App\Support\Format')

<x-layouts.public :seo="$seo">
    <section class="hm-container hm-rp" aria-labelledby="yayin-baslik">
        <div class="hm-rp__cover">
            @if ($coverUrl)
                <img src="{{ $coverUrl }}" alt="{{ __('site.release_page.cover_alt', ['title' => $release->displayTitle()]) }}" width="720" height="720" fetchpriority="high">
            @else
                <span class="hm-rp__cover-empty" aria-hidden="true"><x-lucide-disc-3 class="hm-icon" width="56" height="56" /></span>
            @endif
        </div>

        <div class="hm-rp__info">
            <p class="hm-eyebrow hm-eyebrow--dot">{{ $release->type?->label() }}</p>
            <h1 id="yayin-baslik" class="hm-rp__title">{{ $release->displayTitle() }}</h1>
            @if ($artist !== '')<p class="hm-rp__artist">{{ $artist }}</p>@endif
            @php($profiles = $release->artists->filter(fn ($credit) => $credit->artist !== null)->unique('artist_id'))
            @if ($profiles->isNotEmpty())
                <p class="hm-rp__profiles">
                    @foreach ($profiles as $credit)
                        <a class="hm-link" href="{{ route('artist-page.show', $credit->artist) }}">{{ __('site.artist_page.link', ['name' => $credit->artist->name]) }}</a>
                    @endforeach
                </p>
            @endif
            <p class="hm-rp__meta">
                @if ($live)
                    {{ __('site.release_page.released_on', ['date' => Format::longDate($release->release_date)]) }}
                @else
                    {{ __('site.release_page.coming_on', ['date' => Format::longDate($release->release_date)]) }}
                @endif
                · {{ trans_choice('site.release_page.tracks', $release->tracks->count(), ['count' => $release->tracks->count()]) }}
            </p>

            @if ($live && $storeLinks->isNotEmpty())
                <ul class="hm-rp__stores" aria-label="{{ __('site.release_page.listen') }}">
                    @foreach ($storeLinks as $link)
                        <li>
                            <a href="{{ $link->url }}" class="hm-rp__store" target="_blank" rel="noopener">
                                <span>{{ $link->platform->name }}</span>
                                <span class="hm-rp__store-go" aria-hidden="true"><x-lucide-arrow-up-right class="hm-icon" width="16" height="16" /></span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @elseif ($live)
                <p class="hm-lead m-0">{{ __('site.release_page.links_soon') }}</p>
            @else
                <div class="hm-rp__notify">
                    <h2 class="hm-rp__notify-title">{{ __('site.release_page.notify_title') }}</h2>
                    <p class="m-0 text-ink-muted">{{ __('site.release_page.notify_body') }}</p>
                    <x-ui.flash />
                    <form method="POST" action="{{ route('release-page.subscribe', $release) }}" class="grid gap-3" novalidate>
                        @csrf
                        <x-ui.field name="email" type="email" :label="__('site.release_page.email')" bag="subscribe" autocomplete="email" required />
                        <x-ui.checkbox name="consent" bag="subscribe">
                            @if ($privacyUrl)
                                {!! __('site.release_page.consent', ['link' => '<a class="hm-link" href="'.e($privacyUrl).'">'.e(__('site.release_page.privacy_link')).'</a>']) !!}
                            @else
                                {{ __('site.release_page.consent_plain') }}
                            @endif
                        </x-ui.checkbox>
                        <x-ui.turnstile />
                        @error('turnstile', 'subscribe')
                            <x-ui.alert tone="danger" :title="$message" />
                        @enderror
                        <div><x-ui.button type="submit" variant="primary" icon="bell">{{ __('site.release_page.notify_submit') }}</x-ui.button></div>
                    </form>
                </div>
            @endif

            <button type="button" class="hm-rp__share" data-copy="{{ route('release-page.show', $release) }}">
                <x-lucide-link class="hm-icon" width="16" height="16" aria-hidden="true" />
                <span>{{ __('site.release_page.copy_link') }}</span>
                <span data-copy-done hidden role="status">· {{ __('site.home.email_copied') }}</span>
            </button>
        </div>
    </section>

    @if ($spotifyEmbed && $live)
        <section class="hm-container hm-rp__player" aria-label="Spotify">
            <iframe src="{{ $spotifyEmbed }}" title="{{ __('site.release_page.player', ['title' => $release->displayTitle()]) }}" width="100%" height="352" loading="lazy"
                allow="autoplay; clipboard-write; encrypted-media; fullscreen; picture-in-picture"></iframe>
        </section>
    @endif

    @if ($release->tracks->count() > 1)
        <section class="hm-container hm-rp__tracks" aria-labelledby="parcalar-baslik">
            <h2 id="parcalar-baslik" class="hm-eyebrow hm-eyebrow--dot">{{ __('site.release_page.tracklist') }}</h2>
            <ol class="hm-rp__list">
                @foreach ($release->tracks as $track)
                    <li>
                        <span class="hm-rp__num">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                        <span class="hm-rp__track">{{ $track->title }}@if ($track->version) ({{ $track->version }})@endif</span>
                        @if ($track->duration_ms)<span class="hm-rp__dur">{{ Format::duration($track->duration_ms) }}</span>@endif
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    <p class="hm-container hm-rp__credit">{{ __('site.release_page.credit') }}</p>
</x-layouts.public>
