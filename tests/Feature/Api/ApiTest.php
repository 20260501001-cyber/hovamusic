<?php

use App\Domain\Billing\PolarWebhookProcessor;
use App\Enums\ReleaseStatus;
use App\Enums\SubscriptionStatus;
use App\Models\ApiKey;
use App\Models\ApiWebhook;
use App\Models\ApiWebhookDelivery;
use App\Models\Artist;
use App\Models\Release;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('private');
    Notification::fake();
    fakeAudioProbe();
});

function apiSubscription(User $user, array $overrides = []): Subscription
{
    $subscription = new Subscription(array_merge([
        'kind' => Subscription::KIND_API,
        'provider' => 'manual',
        'status' => SubscriptionStatus::Active,
        'started_at' => now()->subDay(),
        'current_period_start' => now()->subDay(),
        'current_period_end' => now()->addMonth(),
    ], $overrides));
    $subscription->user()->associate($user);
    $subscription->save();

    return $subscription;
}

/**
 * @return array{0: User, 1: string}
 */
function apiClient(?User $user = null): array
{
    $user ??= User::factory()->create();
    apiSubscription($user);
    [, $plain] = ApiKey::issue($user, 'test');

    return [$user, $plain];
}

function apiDeclarations(): array
{
    return collect(config('hova.consents.release'))->keys()->mapWithKeys(fn ($key) => [$key => true])->all();
}

it('rejects missing, wrong and revoked keys and inactive subscriptions', function () {
    $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
    $this->getJson('/api/v1/me', ['Authorization' => 'Bearer hova_yanlis'])->assertUnauthorized();

    [$user, $key] = apiClient();
    $this->getJson('/api/v1/me', ['Authorization' => "Bearer {$key}"])->assertOk()->assertJsonPath('data.id', $user->ulid);

    $user->apiSubscriptions()->update(['status' => SubscriptionStatus::Revoked, 'ended_at' => now()->subMinute()]);
    $this->getJson('/api/v1/me', ['Authorization' => "Bearer {$key}"])->assertForbidden()->assertJsonPath('error.code', 'api_inactive');

    apiSubscription($user);
    ApiKey::query()->update(['revoked_at' => now()]);
    $this->getJson('/api/v1/me', ['Authorization' => "Bearer {$key}"])->assertUnauthorized();
});

it('does not treat the API add-on as a distribution plan', function () {
    [$user] = apiClient();

    expect($user->activeSubscription())->toBeNull()
        ->and($user->hasApiAccess())->toBeTrue();
});

it('creates an artist, a release and a track and uploads audio in chunks', function () {
    [$user, $key] = apiClient();
    $auth = ['Authorization' => "Bearer {$key}"];

    $artist = $this->postJson('/api/v1/artists', ['name' => 'Mavi Gökyüzü'], $auth)->assertCreated()->json('data');
    expect($artist['create_new_spotify'])->toBeTrue();

    $release = $this->postJson('/api/v1/releases', [
        'type' => 'single',
        'title' => 'Gece',
        'primary_artists' => [$artist['id']],
        'featuring' => [['name' => 'Konuk Sanatçı']],
        'language' => 'tr',
        'release_date' => now()->addMonth()->toDateString(),
        'p_line' => 'Mavi Gökyüzü',
        'upc' => '12345678901234567',
    ], $auth)->assertCreated();

    $release->assertJsonPath('data.title', 'Gece')
        ->assertJsonPath('data.artists.0.artist_id', $artist['id'])
        ->assertJsonPath('data.artists.1.name', 'Konuk Sanatçı')
        ->assertJsonPath('data.status', 'draft');
    expect($release->json('warnings.upc'))->not->toBeNull();

    $releaseId = $release->json('data.id');
    $track = $this->postJson("/api/v1/releases/{$releaseId}/tracks", ['title' => 'Gece', 'composers' => ['Ayşe Yılmaz'], 'lyricists' => ['Ayşe Yılmaz']], $auth)
        ->assertCreated()->assertJsonPath('data.composers.0', 'Ayşe Yılmaz')->json('data');

    $bytes = wavBytes(20_000);
    $upload = $this->postJson("/api/v1/tracks/{$track['id']}/audio", ['name' => 'gece.wav', 'size' => strlen($bytes)], $auth)->assertCreated()->json('data');
    $half = intdiv(strlen($bytes), 2);

    $this->call('PATCH', $upload['upload_url'], [], [], [], ['HTTP_AUTHORIZATION' => "Bearer {$key}", 'HTTP_UPLOAD_OFFSET' => '0', 'CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], substr($bytes, 0, $half))->assertOk();
    $this->call('PATCH', $upload['upload_url'], [], [], [], ['HTTP_AUTHORIZATION' => "Bearer {$key}", 'HTTP_UPLOAD_OFFSET' => '5', 'CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], 'x')
        ->assertStatus(409)->assertJsonPath('error.offset', $half);
    $this->call('PATCH', $upload['upload_url'], [], [], [], ['HTTP_AUTHORIZATION' => "Bearer {$key}", 'HTTP_UPLOAD_OFFSET' => (string) $half, 'CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], substr($bytes, $half))
        ->assertOk()->assertJsonPath('data.status', 'completed');

    $this->getJson("/api/v1/releases/{$releaseId}", $auth)->assertOk()->assertJsonPath('data.tracks.0.audio.status', 'valid');
    $this->getJson("/api/v1/releases/{$releaseId}/validation", $auth)->assertOk()->assertJsonPath('data.ready', false);
});

it('submits a complete release without a distribution plan and reports status by webhook', function () {
    Http::fake(['hooks.example.com/*' => Http::response('ok')]);
    $release = Release::factory()->complete()->create();
    [$user, $key] = apiClient($release->user);
    $webhook = new ApiWebhook(['url' => 'https://hooks.example.com/hova']);
    $webhook->user()->associate($user);
    $webhook->forceFill(['secret' => 'whsec_test'])->save();

    $this->postJson("/api/v1/releases/{$release->ulid}/submit", ['declarations' => apiDeclarations()], ['Authorization' => "Bearer {$key}"])
        ->assertOk()->assertJsonPath('data.status', 'in_review');

    $this->patchJson("/api/v1/releases/{$release->ulid}", ['title' => 'Yeni'], ['Authorization' => "Bearer {$key}"])
        ->assertStatus(409)->assertJsonPath('error.code', 'not_editable');

    Http::assertSent(function (ClientRequest $request): bool {
        [$t, $v1] = array_map(fn ($part) => explode('=', $part, 2)[1], explode(',', $request->header('Hova-Signature')[0]));

        return $request->url() === 'https://hooks.example.com/hova'
            && $request['type'] === 'release.status_changed'
            && $request['data']['to'] === 'in_review'
            && hash_equals(hash_hmac('sha256', $t.'.'.$request->body(), 'whsec_test'), $v1);
    });
    expect(ApiWebhookDelivery::query()->sole()->status)->toBe(ApiWebhookDelivery::DELIVERED);
});

it('requires every declaration to be accepted', function () {
    $release = Release::factory()->complete()->create();
    [, $key] = apiClient($release->user);

    $this->postJson("/api/v1/releases/{$release->ulid}/submit", ['declarations' => []], ['Authorization' => "Bearer {$key}"])->assertUnprocessable();
    expect($release->fresh()->status)->toBe(ReleaseStatus::Draft);
});

it('keeps releases private to their owner', function () {
    $release = Release::factory()->complete()->create();
    [, $key] = apiClient();
    $auth = ['Authorization' => "Bearer {$key}"];

    $this->getJson("/api/v1/releases/{$release->ulid}", $auth)->assertForbidden();
    $this->patchJson("/api/v1/releases/{$release->ulid}", ['title' => 'X'], $auth)->assertForbidden();
    $this->postJson("/api/v1/releases/{$release->ulid}/tracks", [], $auth)->assertForbidden();
    $this->getJson('/api/v1/artists/'.Artist::query()->first()->ulid, $auth)->assertNotFound();
    $this->getJson('/api/v1/releases', $auth)->assertOk()->assertJsonCount(0, 'data');
});

it('returns balance and stats', function () {
    [, $key] = apiClient();
    $auth = ['Authorization' => "Bearer {$key}"];

    $this->getJson('/api/v1/earnings/balance', $auth)->assertOk()->assertJsonPath('data.available', '0.00');
    $this->getJson('/api/v1/earnings/stats?group_by=platform', $auth)->assertOk()->assertJsonPath('data.rows', []);
    $this->getJson('/api/v1/reference', $auth)->assertOk()->assertJsonStructure(['data' => ['genres', 'languages', 'platforms', 'declarations']]);
});

it('turns a Polar subscription for the API product into API access', function () {
    $user = User::factory()->create();
    app(Settings::class)->put(['api_polar_product_id' => 'prod_api']);

    app(PolarWebhookProcessor::class)->handle('evt_api', [
        'type' => 'subscription.active',
        'data' => [
            'id' => 'sub_api',
            'status' => 'active',
            'product_id' => 'prod_api',
            'customer_id' => 'cus_api',
            'customer' => ['id' => 'cus_api', 'external_id' => $user->ulid, 'email' => $user->email],
            'current_period_start' => now()->toIso8601String(),
            'current_period_end' => now()->addMonth()->toIso8601String(),
            'modified_at' => now()->toIso8601String(),
        ],
    ]);

    expect(Subscription::query()->sole()->kind)->toBe(Subscription::KIND_API)
        ->and($user->hasApiAccess())->toBeTrue()
        ->and($user->activeSubscription())->toBeNull();
});

it('manages keys and webhooks from the panel', function () {
    [$user] = apiClient();

    $this->actingAs($user)->post(route('panel.extras.api.keys.store'), ['name' => 'Sitem'])->assertSessionHas('api_new_key');
    $plain = session('api_new_key');
    expect(str_starts_with($plain, 'hova_'))->toBeTrue()
        ->and(ApiKey::query()->where('token_hash', ApiKey::hash($plain))->exists())->toBeTrue()
        ->and(ApiKey::query()->where('name', 'Sitem')->value('token_hash'))->not->toBe($plain);

    $this->actingAs($user)->put(route('panel.extras.api.webhook.save'), ['url' => 'https://127.0.0.1/hook'])->assertSessionHasErrorsIn('webhook', 'url');
    $this->actingAs($user)->put(route('panel.extras.api.webhook.save'), ['url' => 'http://hooks.example.com/hook'])->assertSessionHasErrorsIn('webhook', 'url');
    $this->actingAs($user)->put(route('panel.extras.api.webhook.save'), ['url' => 'https://hooks.example.com/hook'])->assertSessionHas('api_new_secret');

    $this->actingAs($user)->get(route('panel.extras.api'))->assertOk()->assertSee('https://hooks.example.com/hook');
    $this->actingAs($user)->get(route('panel.extras.index'))->assertOk();
    $this->get(route('api-docs'))->assertOk()->assertSee('/api/v1');
});

it('does not let a user without the add-on create keys', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('panel.extras.api.keys.store'), ['name' => 'Sitem'])->assertForbidden();
    $this->actingAs($user)->get(route('panel.extras.api'))->assertOk()->assertSee(__('api.page.inactive_title'));
});
