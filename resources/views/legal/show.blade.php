<x-layouts.public :seo="$seo">
    <section class="hm-container hm-page-hero" aria-labelledby="sayfa-baslik">
        <p class="hm-eyebrow">{{ __('site.legal.eyebrow') }}</p>
        <h1 id="sayfa-baslik" class="hm-display-l m-0">{{ $document->title }}</h1>
        @if ($version)
            <p class="hm-lead m-0">
                {{ __('site.legal.version', ['version' => $version->version, 'date' => \App\Support\Format::longDate($version->published_at?->timezone(config('hova.display_timezone')))]) }}
            </p>
        @endif
    </section>

    <section class="hm-container pb-16">
        @if ($version)
            <div class="hm-home-card hm-legal"><div class="hm-prose">{!! $version->html() !!}</div></div>
        @else
            <x-ui.alert tone="warning" :title="__('site.legal.pending_title')">{{ __('site.legal.pending_body') }}</x-ui.alert>
        @endif
    </section>
</x-layouts.public>
