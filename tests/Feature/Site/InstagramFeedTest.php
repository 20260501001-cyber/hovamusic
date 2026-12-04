<?php

use App\Domain\Instagram\FakeInstagramFeed;
use App\Domain\Instagram\InstagramFeed;
use App\Domain\Instagram\InstagramGraphFeed;
use App\Domain\Instagram\InstagramMedia;
use App\Domain\Instagram\InstagramSync;
use App\Domain\Instagram\InstagramTokenStore;
use App\Models\InstagramPost;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

function igImage(): string
{
    $image = imagecreatetruecolor(1080, 1080);
    imagefill($image, 0, 0, imagecolorallocate($image, 76, 59, 255));
    ob_start();
    imagejpeg($image);

    return (string) ob_get_clean();
}

function igMedia(string $id, string $caption = 'Yeni çıkış', string $type = 'IMAGE', string $daysAgo = '1'): InstagramMedia
{
    return new InstagramMedia($id, $type, $caption, "https://www.instagram.com/p/{$id}/", "https://cdn.example.test/{$id}.jpg", CarbonImmutable::now()->subDays((int) $daysAgo));
}

beforeEach(function () {
    Storage::fake('public');
    $this->feed = app(InstagramFeed::class);
});

it('stores new posts with a local webp image and shows them on the home page', function () {
    $this->feed->media = [igMedia('111', "Yeni single yayında!\n#hovamusic"), igMedia('222', 'Reels', 'VIDEO', '3')];
    $this->feed->images = ['https://cdn.example.test/111.jpg' => igImage(), 'https://cdn.example.test/222.jpg' => igImage()];

    $result = app(InstagramSync::class)->run();

    expect($result)->toMatchArray(['added' => 2, 'removed' => 0, 'failed' => 0]);

    $post = InstagramPost::query()->where('media_id', '111')->firstOrFail();
    expect($post->image_path)->toBe('instagram/111.webp')
        ->and($post->image_width)->toBe(720)
        ->and($post->headline())->toBe('Yeni single yayında!');
    Storage::disk('public')->assertExists('instagram/111.webp');

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Yeni single yayında!')
        ->assertSee('https://www.instagram.com/p/111/', false)
        ->assertSee('Video');
});

it('removes posts that left the feed and keeps existing images', function () {
    $this->feed->media = [igMedia('111'), igMedia('222')];
    $this->feed->images = ['https://cdn.example.test/111.jpg' => igImage(), 'https://cdn.example.test/222.jpg' => igImage()];
    app(InstagramSync::class)->run();

    $this->feed->media = [igMedia('333'), igMedia('111', 'Düzenlenmiş açıklama')];
    $this->feed->images = ['https://cdn.example.test/333.jpg' => igImage()];

    $result = app(InstagramSync::class)->run();

    expect($result)->toMatchArray(['added' => 1, 'updated' => 1, 'removed' => 1])
        ->and(InstagramPost::query()->pluck('media_id')->sort()->values()->all())->toBe(['111', '333'])
        ->and(InstagramPost::query()->where('media_id', '111')->value('caption'))->toBe('Düzenlenmiş açıklama');
    Storage::disk('public')->assertMissing('instagram/222.webp');
});

it('skips a new post whose image cannot be downloaded and keeps posts on an empty response', function () {
    $this->feed->media = [igMedia('111'), igMedia('222')];
    $this->feed->images = ['https://cdn.example.test/111.jpg' => igImage()];

    expect(app(InstagramSync::class)->run())->toMatchArray(['added' => 1, 'failed' => 1]);

    $this->feed->media = [];
    app(InstagramSync::class)->run();

    expect(InstagramPost::query()->count())->toBe(1);
});

it('serves the home page from a serializing cache that refuses objects, like production', function () {
    config(['cache.stores.array.serialize' => true, 'cache.serializable_classes' => false]);
    app('cache')->forgetDriver('array');

    $this->feed->media = [igMedia('111', 'Önbellekten gelen gönderi')];
    $this->feed->images = ['https://cdn.example.test/111.jpg' => igImage()];
    app(InstagramSync::class)->run();

    $this->get(route('home'))->assertOk();
    $this->get(route('home'))->assertOk()->assertSee('Önbellekten gelen gönderi');
});

it('hides the instagram section when there are no posts', function () {
    $this->get(route('home'))->assertOk()->assertDontSee('id="instagram"', false);
});

it('runs from the console command and refreshes the token when due', function () {
    $this->feed->media = [igMedia('111')];
    $this->feed->images = ['https://cdn.example.test/111.jpg' => igImage()];

    $this->artisan('hova:instagram-sync')->assertSuccessful();

    expect($this->feed->refreshes)->toBe(1)
        ->and(InstagramPost::query()->count())->toBe(1);
});

it('skips quietly when instagram is not configured', function () {
    $this->feed->available = false;

    $this->artisan('hova:instagram-sync')->assertSuccessful();

    expect(InstagramPost::query()->count())->toBe(0);
});

it('reads media from the graph api and stores the refreshed token encrypted', function () {
    Http::fake([
        'graph.instagram.com/me/media*' => Http::response(['data' => [
            ['id' => '1', 'media_type' => 'IMAGE', 'media_url' => 'https://cdn.example.test/1.jpg', 'permalink' => 'https://www.instagram.com/p/1/', 'timestamp' => '2026-12-01T10:00:00+0000', 'caption' => 'Merhaba'],
            ['id' => '2', 'media_type' => 'VIDEO', 'thumbnail_url' => 'https://cdn.example.test/2.jpg', 'permalink' => 'https://www.instagram.com/p/2/', 'timestamp' => '2026-11-30T10:00:00+0000'],
            ['id' => '3', 'media_type' => 'VIDEO', 'permalink' => 'https://www.instagram.com/p/3/', 'timestamp' => '2026-11-29T10:00:00+0000'],
        ]]),
        'graph.instagram.com/refresh_access_token*' => Http::response(['access_token' => 'yeni-token', 'token_type' => 'bearer', 'expires_in' => 5184000]),
    ]);

    $store = new InstagramTokenStore(app(Settings::class), 'ilk-token');
    $feed = new InstagramGraphFeed($store);

    $media = $feed->latest(9);

    expect($media)->toHaveCount(2)
        ->and($media[1]->imageUrl)->toBe('https://cdn.example.test/2.jpg');

    $feed->refreshToken();

    expect($store->token())->toBe('yeni-token')
        ->and((string) app(Settings::class)->get('instagram_token'))->not->toContain('yeni-token')
        ->and($store->refreshDue())->toBeFalse()
        ->and((new InstagramTokenStore(app(Settings::class), 'baska-token'))->token())->toBe('baska-token');

    Http::assertSent(fn ($request) => str_contains($request->url(), 'access_token=ilk-token'));
});

it('uses the fake feed in tests', function () {
    expect(app(InstagramFeed::class))->toBeInstanceOf(FakeInstagramFeed::class);
});
