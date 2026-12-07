<x-layouts.panel :title="__('api.extras.title')">
    <div class="hm-page-head">
        <h1 class="hm-h1">{{ __('api.extras.title') }}</h1>
        <p class="hm-muted m-0">{{ __('api.extras.intro') }}</p>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="hm-card">
            <div class="hm-card__head">
                <h2 class="hm-h3 flex items-center gap-2"><x-lucide-sliders-horizontal class="hm-icon" width="20" height="20" aria-hidden="true" />{{ __('api.extras.studio_title') }}</h2>
                <p class="hm-muted m-0 text-sm">{{ __('api.extras.studio_body') }}</p>
            </div>
            <div class="hm-card__body">
                <x-ui.button :href="route('panel.studio.index')" icon-right="arrow-right">{{ __('api.extras.studio_cta') }}</x-ui.button>
            </div>
        </section>

        <section class="hm-card">
            <div class="hm-card__head">
                <h2 class="hm-h3 flex items-center gap-2">
                    <x-lucide-code-xml class="hm-icon" width="20" height="20" aria-hidden="true" />{{ __('api.extras.api_title') }}
                    @if ($apiActive)<span class="hm-badge hm-badge--success">{{ __('api.extras.active') }}</span>@endif
                </h2>
                <p class="hm-muted m-0 text-sm">{{ __('api.extras.api_body') }}</p>
                @if ($apiPrice && ! $apiActive)<p class="m-0 font-medium">{{ $apiPrice }}</p>@endif
            </div>
            <div class="hm-card__body">
                <x-ui.button :href="route('panel.extras.api')" variant="primary" icon-right="arrow-right">{{ __('api.extras.api_cta') }}</x-ui.button>
            </div>
        </section>
    </div>
</x-layouts.panel>
