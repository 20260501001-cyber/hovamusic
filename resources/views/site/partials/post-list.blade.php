@use('App\Support\Format')

<ul class="hm-post-cards">
    @foreach ($posts as $post)
        <li>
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
