{{-- Hova'nın Spotify hesabında o an çalan parça; JS ile doldurulur, çalmıyorsa gizli kalır. --}}
<a class="hm-now" data-now-playing="{{ route('now-playing') }}" href="#" target="_blank" rel="noopener" hidden>
    <img class="hm-now__art" data-now-art alt="" width="44" height="44" hidden>
    <span class="hm-now__eq" aria-hidden="true"><span></span><span></span><span></span></span>
    <span class="hm-now__text">
        <span class="hm-now__label" data-now-label data-hova="{{ __('site.now_playing.hova') }}">{{ __('site.now_playing.label') }}</span>
        <span class="hm-now__title" data-now-title></span>
    </span>
    <x-lucide-arrow-up-right class="hm-icon hm-now__go" width="16" height="16" aria-hidden="true" />
</a>
