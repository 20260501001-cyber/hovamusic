<x-layouts.public :title="__('site.api_docs.title')" :description="__('site.api_docs.description')">
    <section class="hm-container hm-page-hero" aria-labelledby="sayfa-baslik">
        <p class="hm-eyebrow">{{ __('site.api_docs.eyebrow') }}</p>
        <h1 id="sayfa-baslik" class="hm-display-l m-0">{{ __('site.api_docs.title') }}</h1>
        <p class="hm-lead m-0">{{ __('site.api_docs.lead') }}</p>
    </section>

    <section class="hm-container pb-16">
        <article class="hm-prose hm-prose--docs">{!! $html !!}</article>
    </section>
</x-layouts.public>
