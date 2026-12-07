@use('App\Support\Format')

<x-layouts.panel :title="__('api.page.title')">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="hm-page-head">
            <p class="hm-eyebrow"><a class="hm-link" href="{{ route('panel.extras.index') }}">{{ __('api.extras.title') }}</a></p>
            <h1 class="hm-h1">{{ __('api.page.title') }}</h1>
            <p class="hm-muted m-0">{{ __('api.page.intro') }}</p>
        </div>
        <x-ui.button :href="route('api-docs')" icon="book-open" target="_blank" rel="noopener">{{ __('api.page.docs') }}</x-ui.button>
    </div>

    @error('api', 'api')
        <x-ui.alert tone="danger" :title="$message" />
    @enderror

    @if (! $active)
        <section class="hm-card">
            <div class="hm-card__head">
                <h2 class="hm-h3">{{ __('api.page.inactive_title') }}</h2>
                <p class="hm-muted m-0 text-sm">{{ __('api.page.inactive_body') }}</p>
                <p class="hm-muted m-0 text-sm">{{ __('api.page.no_plan_needed') }}</p>
            </div>
            <div class="hm-card__body">
                @if (request()->boolean('odeme'))
                    <x-ui.alert tone="info" :title="__('api.page.payment_pending')" />
                @elseif ($available)
                    <form method="POST" action="{{ route('panel.extras.api.subscribe') }}">
                        @csrf
                        <x-ui.button type="submit" variant="primary" icon="credit-card">{{ $price ? __('api.page.subscribe_price', ['price' => $price]) : __('api.page.subscribe') }}</x-ui.button>
                    </form>
                @else
                    <p class="m-0 text-ink-muted">{{ __('api.page.unavailable') }}</p>
                @endif
            </div>
        </section>
    @else
        <section class="hm-card">
            <div class="hm-card__head">
                <h2 class="hm-h3 flex items-center gap-2">{{ __('api.page.active_title') }} <span class="hm-badge hm-badge--success">{{ __('api.extras.active') }}</span></h2>
                @if ($subscription?->current_period_end)
                    <p class="hm-muted m-0 text-sm">{{ $subscription->cancel_at_period_end
                        ? __('api.page.ends', ['date' => Format::longDate($subscription->current_period_end->timezone(config('hova.display_timezone')))])
                        : __('api.page.renews', ['date' => Format::longDate($subscription->current_period_end->timezone(config('hova.display_timezone')))]) }}</p>
                @endif
            </div>
            <div class="hm-card__body flex flex-wrap items-center gap-4">
                <span class="hm-muted text-sm">{{ __('api.page.base_url') }}:</span>
                <code class="hm-code">{{ $baseUrl }}</code>
                @if ($portalAvailable)
                    <form method="POST" action="{{ route('panel.plans.portal') }}">
                        @csrf
                        <x-ui.button type="submit" size="s" variant="ghost" icon="settings">{{ __('api.page.manage') }}</x-ui.button>
                    </form>
                @endif
            </div>
        </section>

        <section class="hm-card" aria-labelledby="anahtarlar">
            <div class="hm-card__head">
                <h2 id="anahtarlar" class="hm-h3">{{ __('api.keys.title') }}</h2>
                <p class="hm-muted m-0 text-sm">{{ __('api.keys.help') }}</p>
            </div>
            <div class="hm-card__body grid gap-4">
                @if ($newKey)
                    <x-ui.alert tone="success" :title="__('api.keys.created_title')">
                        <p class="m-0">{{ __('api.keys.created_body') }}</p>
                        <p class="m-0 mt-2 flex flex-wrap items-center gap-2"><code class="hm-code hm-code--secret">{{ $newKey }}</code>
                            <button type="button" class="hm-btn hm-btn--ghost hm-btn--s" data-copy="{{ $newKey }}">{{ __('api.keys.copy') }}</button></p>
                    </x-ui.alert>
                @endif

                @forelse ($keys as $key)
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-3">
                        <span>
                            <span class="font-medium">{{ $key->name }}</span>
                            <code class="hm-code">{{ $key->token_prefix }}…</code>
                            <span class="hm-muted text-sm">· {{ $key->last_used_at ? __('api.keys.last_used', ['date' => Format::shortDate($key->last_used_at->timezone(config('hova.display_timezone')))]) : __('api.keys.never_used') }}</span>
                        </span>
                        <form method="POST" action="{{ route('panel.extras.api.keys.destroy', $key) }}" data-confirm="{{ __('api.keys.revoke_confirm') }}">
                            @csrf
                            @method('DELETE')
                            <x-ui.button type="submit" size="s" variant="ghost" icon="trash-2">{{ __('api.keys.revoke') }}</x-ui.button>
                        </form>
                    </div>
                @empty
                    <p class="m-0 text-ink-muted">{{ __('api.keys.empty') }}</p>
                @endforelse

                <form method="POST" action="{{ route('panel.extras.api.keys.store') }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    <x-ui.field name="name" id="key-name" :label="__('api.keys.name')" :placeholder="__('api.keys.name_placeholder')" bag="apiKey" required />
                    <x-ui.button type="submit" variant="primary" icon="key-round">{{ __('api.keys.create') }}</x-ui.button>
                </form>
            </div>
        </section>

        <section class="hm-card" aria-labelledby="webhook">
            <div class="hm-card__head">
                <h2 id="webhook" class="hm-h3">{{ __('api.webhook.title') }}</h2>
                <p class="hm-muted m-0 text-sm">{{ __('api.webhook.help') }}</p>
            </div>
            <div class="hm-card__body grid gap-4">
                @if ($webhook && ! $webhook->is_active)
                    <x-ui.alert tone="warning" :title="__('api.webhook.disabled')" />
                @endif

                @if ($newSecret)
                    <x-ui.alert tone="success" :title="__('api.webhook.secret_title')">
                        <p class="m-0">{{ __('api.webhook.secret_body') }}</p>
                        <p class="m-0 mt-2 flex flex-wrap items-center gap-2"><code class="hm-code hm-code--secret">{{ $newSecret }}</code>
                            <button type="button" class="hm-btn hm-btn--ghost hm-btn--s" data-copy="{{ $newSecret }}">{{ __('api.keys.copy') }}</button></p>
                    </x-ui.alert>
                @endif

                <form method="POST" action="{{ route('panel.extras.api.webhook.save') }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    @method('PUT')
                    <x-ui.field name="url" id="webhook-url" type="url" :label="__('api.webhook.url')" :value="old('url', $webhook?->url)" placeholder="https://siten.com/hova-webhook" bag="webhook" required />
                    <x-ui.button type="submit" variant="primary" icon="check">{{ __('api.webhook.save') }}</x-ui.button>
                </form>

                @if ($webhook)
                    <div class="flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('panel.extras.api.webhook.test') }}">@csrf<x-ui.button type="submit" size="s" icon="send">{{ __('api.webhook.test') }}</x-ui.button></form>
                        <form method="POST" action="{{ route('panel.extras.api.webhook.rotate') }}">@csrf<x-ui.button type="submit" size="s" variant="ghost" icon="refresh-cw">{{ __('api.webhook.rotate') }}</x-ui.button></form>
                        <form method="POST" action="{{ route('panel.extras.api.webhook.delete') }}">@csrf @method('DELETE')<x-ui.button type="submit" size="s" variant="ghost" icon="trash-2">{{ __('api.webhook.delete') }}</x-ui.button></form>
                    </div>

                    <h3 class="hm-label m-0">{{ __('api.webhook.deliveries') }}</h3>
                    @forelse ($deliveries as $delivery)
                        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                            <span><code class="hm-code">{{ $delivery->event }}</code> <span class="hm-muted">{{ Format::shortDate($delivery->created_at->timezone(config('hova.display_timezone'))) }} {{ $delivery->created_at->timezone(config('hova.display_timezone'))->format('H:i') }}</span></span>
                            <span @class(['hm-badge', 'hm-badge--success' => $delivery->status === 'delivered', 'hm-badge--danger' => $delivery->status === 'failed', 'hm-badge--info' => $delivery->status === 'pending'])>{{ __('api.webhook.status.'.$delivery->status) }}@if ($delivery->response_status) · {{ $delivery->response_status }}@endif</span>
                        </div>
                    @empty
                        <p class="m-0 text-ink-muted">{{ __('api.webhook.no_deliveries') }}</p>
                    @endforelse
                @endif
            </div>
        </section>
    @endif
</x-layouts.panel>
