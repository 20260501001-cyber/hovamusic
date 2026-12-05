<x-layouts.public :seo="$seo">
    <section class="hm-container hm-ap" aria-labelledby="sanatci-baslik">
        <header class="hm-ap__head">
            @if ($artist->spotify_image_url)
                <img class="hm-ap__photo" src="{{ $artist->spotify_image_url }}" alt="" width="160" height="160">
            @else
                <span class="hm-ap__photo hm-ap__photo--empty" aria-hidden="true"><x-lucide-mic-vocal class="hm-icon" width="48" height="48" /></span>
            @endif
            <div class="hm-ap__intro">
                <p class="hm-eyebrow hm-eyebrow--dot">{{ __('site.artist_page.eyebrow') }}</p>
                <h1 id="sanatci-baslik" class="hm-ap__name">{{ $artist->name }}</h1>
                @if ($spotifyUrl)
                    <x-ui.button :href="$spotifyUrl" variant="secondary" icon-right="arrow-up-right" target="_blank" rel="noopener">{{ __('site.artist_page.spotify') }}</x-ui.button>
                @endif
            </div>
        </header>

        <section class="hm-ap__block" aria-labelledby="hova-yayinlari">
            <h2 id="hova-yayinlari" class="hm-ap__title">{{ __('site.artist_page.hova_releases') }}</h2>
            <ul class="hm-ap__grid">
                @foreach ($releases as $release)
                    <li>
                        <a class="hm-ap__item" href="{{ $release['url'] }}">
                            @if ($release['cover'])
                                <img src="{{ $release['cover'] }}" alt="" width="320" height="320" loading="lazy">
                            @else
                                <span class="hm-ap__cover-empty" aria-hidden="true"><x-lucide-disc-3 class="hm-icon" width="32" height="32" /></span>
                            @endif
                            <span class="hm-ap__item-title">{{ $release['title'] }}</span>
                            <span class="hm-ap__item-meta">{{ $release['type'] }} · {{ $release['live'] ? $release['year'] : __('site.artist_page.coming') }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>

        @if ($discography !== [])
            <section class="hm-ap__block" aria-labelledby="diskografi">
                <h2 id="diskografi" class="hm-ap__title">{{ __('site.artist_page.discography') }}</h2>
                <ul class="hm-ap__grid">
                    @foreach ($discography as $album)
                        <li>
                            <a class="hm-ap__item" href="{{ $album['url'] }}" target="_blank" rel="noopener">
                                @if ($album['image'])
                                    <img src="{{ $album['image'] }}" alt="" width="320" height="320" loading="lazy">
                                @else
                                    <span class="hm-ap__cover-empty" aria-hidden="true"><x-lucide-disc-3 class="hm-icon" width="32" height="32" /></span>
                                @endif
                                <span class="hm-ap__item-title">{{ $album['name'] }}</span>
                                <span class="hm-ap__item-meta">{{ __('site.artist_page.types.'.($album['type'] ?? 'album')) }}@if ($album['year']) · {{ $album['year'] }}@endif</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
                <p class="hm-ap__note">{{ __('site.artist_page.discography_note') }}</p>
            </section>
        @endif
    </section>
</x-layouts.public>
