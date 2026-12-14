<x-layouts.panel :title="__('artwork.title')">
    <div class="hm-page-head">
        <h1 class="hm-h1">{{ __('artwork.title') }}</h1>
        <p class="hm-muted m-0">{{ __('artwork.intro') }}</p>
    </div>

    @if ($errors->any())
        <x-ui.alert tone="danger" :title="$errors->first()" />
    @endif

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,28rem)]"
        x-data="hmArtworkMaker({ url: @js(route('panel.artwork.preview')), failed: @js(__('artwork.preview_failed')) })">
        <form x-ref="form" method="POST" action="{{ route('panel.artwork.download') }}" enctype="multipart/form-data" class="grid gap-6"
            x-on:input="queue()" x-on:change="queue()">
            @csrf

            <section class="hm-card" aria-labelledby="kapak-metin">
                <div class="hm-card__head">
                    <h2 id="kapak-metin" class="hm-h3">{{ __('artwork.text_title') }}</h2>
                </div>
                <div class="hm-card__body hm-form-grid hm-form-grid--2">
                    <x-ui.field name="artist" :label="__('artwork.fields.artist')" :value="$defaults['artist']" maxlength="120" required />
                    <x-ui.field name="title" :label="__('artwork.fields.title')" :value="$defaults['title']" maxlength="120" required />
                </div>
            </section>

            <section class="hm-card" aria-labelledby="kapak-sablon">
                <div class="hm-card__head">
                    <h2 id="kapak-sablon" class="hm-h3">{{ __('artwork.fields.template') }}</h2>
                </div>
                <div class="hm-card__body grid gap-5">
                    @foreach ([['photo', __('artwork.groups.photo'), $photoTemplates], ['graphic', __('artwork.groups.graphic'), $graphicTemplates]] as [$group, $legend, $options])
                        <fieldset class="grid gap-3">
                            <legend class="hm-label">{{ $legend }}</legend>
                            <div class="grid grid-cols-3 gap-3 sm:grid-cols-6">
                                @foreach ($options as $key => $label)
                                    <div class="hm-choice">
                                        <input type="radio" id="sablon-{{ $key }}" name="template" value="{{ $key }}" class="hm-choice__input" @checked(old('template', $defaults['template']) === $key)>
                                        <label for="sablon-{{ $key }}" class="hm-choice__label">
                                            <img src="{{ route('panel.artwork.sample', $key) }}" alt="" width="240" height="240" loading="lazy" class="block aspect-square w-full rounded-sm">
                                            <span class="hm-choice__title">{{ $label }}</span>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
            </section>

            <section class="hm-card" aria-labelledby="kapak-arka">
                <div class="hm-card__head">
                    <h2 id="kapak-arka" class="hm-h3">{{ __('artwork.fields.background') }}</h2>
                    <p class="hm-muted m-0 text-sm">{{ __('artwork.background_help') }}</p>
                </div>
                <div class="hm-card__body grid gap-5">
                    <fieldset class="grid grid-cols-3 gap-3 sm:grid-cols-6">
                        <legend class="hm-sr">{{ __('artwork.fields.background') }}</legend>
                        @foreach ($backgrounds as $background)
                            <div class="hm-choice">
                                <input type="radio" id="arka-{{ $loop->index }}" name="background" value="{{ $background['key'] }}" class="hm-choice__input" @checked(old('background', $defaults['background']) === $background['key'])>
                                <label for="arka-{{ $loop->index }}" class="hm-choice__label">
                                    <img src="{{ $background['thumb'] }}" alt="" width="160" height="160" loading="lazy" class="block aspect-square w-full rounded-sm">
                                    <span class="hm-choice__title">{{ $background['label'] }}</span>
                                </label>
                            </div>
                        @endforeach
                    </fieldset>

                    <div class="hm-form-grid hm-form-grid--2">
                        <div class="hm-field">
                            <label for="kapak-foto" class="hm-label">{{ __('artwork.fields.photo') }}<span class="hm-label__optional"> · {{ __('ui.optional') }}</span></label>
                            <input id="kapak-foto" type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="hm-input" aria-describedby="kapak-foto-help">
                            <p id="kapak-foto-help" class="hm-field__help">{{ __('artwork.photo_help') }}</p>
                        </div>
                        <x-ui.select name="palette" :label="__('artwork.fields.palette')" :options="$palettes" :selected="$defaults['palette']" :help="__('artwork.palette_help')" />
                    </div>
                </div>
            </section>

            <section class="hm-card" aria-labelledby="kapak-kaydet">
                <div class="hm-card__head">
                    <h2 id="kapak-kaydet" class="hm-h3">{{ __('artwork.save_title') }}</h2>
                    <p class="hm-muted m-0 text-sm">{{ __('artwork.save_body') }}</p>
                </div>
                <div class="hm-card__body grid gap-4">
                    <div>
                        <x-ui.button type="submit" variant="primary" icon="download">{{ __('artwork.download') }}</x-ui.button>
                    </div>

                    @if ($releases->isNotEmpty())
                        <div class="hm-form-grid hm-form-grid--2 items-end">
                            <x-ui.select name="release" :label="__('artwork.fields.release')" :selected="$selected?->ulid"
                                :options="$releases->mapWithKeys(fn ($release) => [$release->ulid => $release->displayTitle()])->all()" />
                            <div>
                                <x-ui.button type="submit" icon="image-plus" formaction="{{ route('panel.artwork.apply') }}">{{ __('artwork.apply') }}</x-ui.button>
                            </div>
                        </div>
                    @else
                        <p class="hm-muted m-0 text-sm">{{ __('artwork.no_releases') }}</p>
                    @endif
                </div>
            </section>
        </form>

        <aside class="lg:sticky lg:top-6 self-start grid gap-3" aria-labelledby="kapak-onizleme">
            <h2 id="kapak-onizleme" class="hm-h3">{{ __('artwork.preview') }}</h2>
            <div class="hm-card overflow-hidden" :aria-busy="loading.toString()">
                <img x-show="src" x-cloak :src="src" alt="{{ __('artwork.preview_alt') }}" width="720" height="720" class="block aspect-square w-full" :class="loading && 'opacity-60'">
                <div x-show="!src" class="aspect-square w-full"></div>
            </div>
            <p class="hm-muted m-0 text-sm" role="status" x-text="error ?? ''"></p>
            <p class="hm-muted m-0 text-sm">{{ __('artwork.size_note') }}</p>
        </aside>
    </div>
</x-layouts.panel>
