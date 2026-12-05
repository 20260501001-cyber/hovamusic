@use('App\Support\Format')

<x-layouts.public :seo="$seo" :floating="true">
    @php($instagramUrl = 'https://www.instagram.com/'.rawurlencode($instagramHandle).'/')
    <div class="hm-home">
        <section class="hm-home-hero" aria-labelledby="hero-baslik">
            <div class="hm-container hm-home-hero__grid">
                <div class="hm-home-hero__head" data-reveal>
                    <p class="hm-eyebrow">{{ __('site.home.eyebrow') }}</p>
                    <h1 id="hero-baslik" class="hm-home-hero__title">{{ __('site.home.title') }}</h1>
                </div>
                <div class="hm-home-hero__side" data-reveal>
                    <p class="hm-home-hero__lead">{{ __('site.home.lead') }}</p>
                    <div class="hm-home-hero__actions">
                        <x-ui.button :href="route('register')" variant="primary" icon-right="arrow-right">{{ __('site.home.cta_primary') }}</x-ui.button>
                        @if ($contactEmail !== '')
                            <span class="hm-mail">
                                <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>
                                <button type="button" class="hm-mail__copy" data-copy="{{ $contactEmail }}" aria-label="{{ __('site.home.email_copy') }}" title="{{ __('site.home.email_copy') }}">
                                    <x-lucide-copy class="hm-icon" width="14" height="14" aria-hidden="true" />
                                    <span data-copy-done hidden role="status">{{ __('site.home.email_copied') }}</span>
                                </button>
                            </span>
                        @else
                            <x-ui.button :href="route('pricing')" variant="secondary">{{ __('site.home.cta_secondary') }}</x-ui.button>
                        @endif
                    </div>
                    @if ($nowPlaying)
                        @include('site.partials.now-playing')
                    @endif
                </div>
            </div>
            <p class="hm-home-wordmark" aria-hidden="true">hova</p>
        </section>

        <section class="hm-home-intro" aria-labelledby="giris-baslik">
            <div class="hm-container hm-home-intro__inner" data-reveal>
                <p class="hm-eyebrow hm-eyebrow--dot">{{ __('site.home.intro_eyebrow') }}</p>
                <h2 id="giris-baslik" class="hm-home-intro__title">{{ __('site.home.intro_title') }}</h2>
                <p class="hm-home-intro__body">{{ __('site.home.intro_body') }}</p>
            </div>
        </section>

        @if ($instagramPosts->isNotEmpty())
            <section class="hm-home-block" id="instagram" aria-labelledby="instagram-baslik">
                <div class="hm-container">
                    <div class="hm-home-block__head" data-reveal>
                        <div class="grid gap-3">
                            <p class="hm-eyebrow hm-eyebrow--dot">{{ __('site.home.instagram_eyebrow') }}</p>
                            <h2 id="instagram-baslik" class="hm-home-block__title">{{ __('site.home.instagram_title') }}</h2>
                            <p class="hm-home-block__lead">{{ __('site.home.instagram_lead', ['handle' => $instagramHandle]) }}</p>
                        </div>
                        <a href="{{ $instagramUrl }}" class="hm-section__more" target="_blank" rel="noopener">{{ __('site.home.instagram_follow') }} <x-lucide-arrow-up-right class="hm-icon" width="16" height="16" aria-hidden="true" /></a>
                    </div>

                    <ul class="hm-ig-grid">
                        @foreach ($instagramPosts as $post)
                            @php($headline = $post->headline() ?: __('site.home.instagram_untitled'))
                            <li data-reveal>
                                <a href="{{ $post->permalink }}" class="hm-ig-card" target="_blank" rel="noopener" aria-label="{{ __('site.home.instagram_open') }}: {{ $headline }}">
                                    <span class="hm-ig-card__thumb">
                                        <img src="{{ $post->imageUrl() }}" alt="" width="{{ $post->image_width }}" height="{{ $post->image_height }}" loading="lazy" decoding="async">
                                        @if ($post->isVideo())
                                            <span class="hm-ig-card__badge"><x-lucide-play class="hm-icon" width="12" height="12" aria-hidden="true" /></span>
                                        @elseif ($post->isAlbum())
                                            <span class="hm-ig-card__badge"><x-lucide-images class="hm-icon" width="12" height="12" aria-hidden="true" /></span>
                                        @endif
                                    </span>
                                    <span class="hm-ig-card__text">
                                        <span class="hm-ig-card__title">{{ $headline }}</span>
                                        <span class="hm-ig-card__meta">
                                            <time datetime="{{ $post->posted_at->toDateString() }}">{{ Format::longDate($post->posted_at->timezone(config('hova.display_timezone'))) }}</time>
                                            · {{ $post->isVideo() ? __('site.home.instagram_video') : ($post->isAlbum() ? __('site.home.instagram_album') : __('site.home.instagram_photo')) }}
                                        </span>
                                    </span>
                                    <span class="hm-ig-card__go" aria-hidden="true"><x-lucide-arrow-up-right class="hm-icon" width="16" height="16" /></span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>
        @endif

        <section class="hm-home-block" id="ne-yapiyoruz" aria-labelledby="hizmet-baslik">
            <div class="hm-container">
                <div class="hm-home-block__head" data-reveal>
                    <div class="grid gap-3">
                        <p class="hm-eyebrow hm-eyebrow--dot">{{ __('site.home.services_eyebrow') }}</p>
                        <h2 id="hizmet-baslik" class="hm-home-block__title">{{ __('site.home.services_title') }}</h2>
                    </div>
                </div>

                <ul class="hm-services">
                    @foreach (__('site.home.services') as $i => $service)
                        <li class="hm-services__item" data-reveal>
                            <span class="hm-services__tag">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }} · {{ $service['tag'] }}</span>
                            <h3 class="hm-services__title">{{ $service['title'] }}</h3>
                            <p class="hm-services__body">{{ $service['body'] }}</p>
                        </li>
                    @endforeach
                </ul>

                @if ($platforms->isNotEmpty())
                    <div class="hm-home-platforms" data-reveal>
                        <p class="hm-eyebrow">{{ __('site.home.platforms_title') }}</p>
                        <p class="hm-home-platforms__list">
                            @foreach ($platforms->take(8) as $name)
                                <span>{{ $name }}</span><span class="hm-home-platforms__dot" aria-hidden="true">·</span>
                            @endforeach
                            <a href="{{ route('platforms') }}">{{ __('site.home.platforms_more') }}</a>
                        </p>
                    </div>
                @endif
            </div>
        </section>

        <section class="hm-home-block" id="nasil-calisir" aria-labelledby="surec-baslik">
            <div class="hm-container">
                <div class="hm-home-block__head" data-reveal>
                    <div class="grid gap-3">
                        <p class="hm-eyebrow hm-eyebrow--dot">{{ __('site.home.process_eyebrow') }}</p>
                        <h2 id="surec-baslik" class="hm-home-block__title">{{ __('site.home.process_title') }}</h2>
                    </div>
                    <a href="{{ route('how') }}" class="hm-section__more">{{ __('site.home.process_link') }} <x-lucide-arrow-right class="hm-icon" width="16" height="16" aria-hidden="true" /></a>
                </div>

                <ol class="hm-steps">
                    @foreach (__('site.steps') as $i => $step)
                        <li class="hm-steps__item" data-reveal>
                            <span class="hm-steps__num">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</span>
                            <h3 class="hm-steps__title">{{ $step['title'] }}</h3>
                            <p class="hm-steps__body">{{ $step['body'] }}</p>
                        </li>
                    @endforeach
                </ol>
            </div>
        </section>

        @php($hasPlans = collect($plans)->flatten()->isNotEmpty())
        <section class="hm-home-block" id="planlar" aria-labelledby="plan-baslik">
            <div class="hm-container">
                <div class="hm-home-block__head" data-reveal>
                    <div class="grid gap-3">
                        <p class="hm-eyebrow hm-eyebrow--dot">{{ __('site.home.plans_eyebrow') }}</p>
                        <h2 id="plan-baslik" class="hm-home-block__title">{{ __('site.home.plans_title') }}</h2>
                    </div>
                    <a href="{{ route('pricing') }}" class="hm-section__more">{{ __('site.home.plans_link') }} <x-lucide-arrow-right class="hm-icon" width="16" height="16" aria-hidden="true" /></a>
                </div>
                @if ($hasPlans)
                    <div class="grid gap-5 lg:grid-cols-2" data-reveal>
                        @foreach (['artist' => __('site.pricing.artist'), 'label' => __('site.pricing.label')] as $audience => $caption)
                            @if ($plans[$audience]->isNotEmpty())
                                <div class="hm-home-card">
                                    @include('site.partials.plan-table', ['plans' => $plans[$audience], 'caption' => $caption, 'compact' => true])
                                </div>
                            @endif
                        @endforeach
                    </div>
                @else
                    <p class="hm-lead m-0">{{ __('site.pricing.empty') }}</p>
                @endif
            </div>
        </section>

        <section class="hm-container hm-cta-panel" aria-labelledby="kapanis-baslik" data-reveal>
            <div class="hm-cta-panel__text">
                <p class="hm-eyebrow hm-eyebrow--dot">{{ __('site.home.closing_eyebrow') }}</p>
                <h2 id="kapanis-baslik" class="hm-cta-panel__title">{{ __('site.home.closing_title') }}</h2>
                <p class="hm-cta-panel__body">{{ __('site.home.closing_body') }}</p>
            </div>
            <a href="{{ route('register') }}" class="hm-cta-panel__btn">{{ __('site.home.cta_primary') }} <x-lucide-arrow-right class="hm-icon" width="18" height="18" aria-hidden="true" /></a>
        </section>

        @if ($posts->isNotEmpty())
            <section class="hm-home-block" id="rehber" aria-labelledby="rehber-baslik">
                <div class="hm-container">
                    <div class="hm-home-block__head" data-reveal>
                        <div class="grid gap-3">
                            <p class="hm-eyebrow hm-eyebrow--dot">{{ __('site.home.blog_eyebrow') }}</p>
                            <h2 id="rehber-baslik" class="hm-home-block__title">{{ __('site.home.blog_title') }}</h2>
                        </div>
                        <a href="{{ route('blog.index') }}" class="hm-section__more">{{ __('site.home.blog_link') }} <x-lucide-arrow-right class="hm-icon" width="16" height="16" aria-hidden="true" /></a>
                    </div>
                    <ul class="hm-post-cards">
                        @foreach ($posts as $post)
                            <li data-reveal>
                                <a href="{{ $post->url() }}" class="hm-post-card">
                                    <span class="hm-post-card__meta">
                                        <time datetime="{{ $post->published_at?->toDateString() }}">{{ Format::longDate($post->published_at?->timezone(config('hova.display_timezone'))) }}</time>
                                        @if ($post->category) · {{ $post->category->name }}@endif
                                    </span>
                                    <span class="hm-post-card__title">{{ $post->title }}</span>
                                    @if ($post->excerpt)<span class="hm-post-card__excerpt">{{ $post->excerpt }}</span>@endif
                                    <span class="hm-post-card__go" aria-hidden="true"><x-lucide-arrow-right class="hm-icon" width="16" height="16" /></span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>
        @endif

        @if ($faqs->isNotEmpty())
            <section class="hm-home-block" id="sss" aria-labelledby="sss-baslik">
                <div class="hm-container">
                    <div class="hm-home-block__head" data-reveal>
                        <div class="grid gap-3">
                            <p class="hm-eyebrow hm-eyebrow--dot">{{ __('site.home.faq_eyebrow') }}</p>
                            <h2 id="sss-baslik" class="hm-home-block__title">{{ __('site.home.faq_title') }}</h2>
                        </div>
                        <a href="{{ route('faq') }}" class="hm-section__more">{{ __('site.home.faq_link') }} <x-lucide-arrow-right class="hm-icon" width="16" height="16" aria-hidden="true" /></a>
                    </div>
                    <div data-reveal>@include('site.partials.faq-list', ['faqs' => $faqs])</div>
                </div>
            </section>
        @endif

        <section class="hm-home-about" aria-label="{{ __('site.home.about_link') }}">
            <div class="hm-container hm-home-about__inner" data-reveal>
                <x-ui.logo :word="false" class="hm-home-about__mark" />
                <p class="hm-home-about__text">{{ __('site.home.about_text') }}</p>
                <p class="hm-home-about__links">
                    <a href="{{ route('about') }}">{{ __('site.home.about_link') }}</a>
                    <span aria-hidden="true">·</span>
                    <a href="{{ $instagramUrl }}" target="_blank" rel="noopener">{{ '@'.$instagramHandle }}</a>
                </p>
            </div>
        </section>
    </div>
</x-layouts.public>
