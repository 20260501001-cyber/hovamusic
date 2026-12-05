<?php

use App\Domain\Billing\PolarWebhookProcessor;
use App\Domain\Studio\AiAudioService;
use App\Domain\Studio\StudioJobs;
use App\Enums\AudioJobKind;
use App\Enums\AudioJobStatus;
use App\Enums\MediaStatus;
use App\Enums\ReleaseStatus;
use App\Models\AudioJob;
use App\Models\MediaFile;
use App\Models\Release;
use App\Models\Track;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('private');
    Notification::fake();
    fakeAudioProbe();
    config(['services.polar.access_token' => 'polar-test-token', 'services.polar.server' => 'sandbox']);

    $this->release = Release::factory()->create();
    $this->user = $this->release->user;
    $audio = MediaFile::factory()->audio()->for($this->user)->create();
    Storage::disk('private')->put($audio->path, wavBytes(2_000));
    $this->track = Track::factory()->for($this->release)->create(['audio_file_id' => $audio->id]);
});

function enableAi(): void
{
    app(Settings::class)->put([
        'studio_ai_master_product_id' => 'prod_master',
        'studio_ai_master_price' => '4,99 $',
        'studio_ai_mix_product_id' => 'prod_mix',
        'studio_ai_mix_price' => '14,99 $',
    ]);
}

function paidOrderEvent(User $user, AudioJob $job, string $id = 'ord_studio'): array
{
    return [
        'type' => 'order.paid',
        'data' => [
            'id' => $id,
            'status' => 'paid',
            'customer_id' => 'cus_s',
            'customer' => ['id' => 'cus_s', 'external_id' => $user->ulid],
            'product_id' => 'prod_master',
            'product' => ['name' => 'Yapay zekâ mastering'],
            'billing_reason' => 'purchase',
            'subtotal_amount' => 499,
            'tax_amount' => 0,
            'total_amount' => 499,
            'currency' => 'usd',
            'metadata' => ['audio_job' => $job->ulid],
            'created_at' => now()->toIso8601String(),
        ],
    ];
}

it('masters a track for free and applies the result to the track', function () {
    $this->actingAs($this->user)
        ->post(route('panel.studio.master'), ['track' => $this->track->ulid, 'kind' => AudioJobKind::MasterBasic->value])
        ->assertRedirect();

    $job = AudioJob::query()->sole();

    expect($job->status)->toBe(AudioJobStatus::Done)
        ->and($job->result->validation_status)->toBe(MediaStatus::Valid);
    Storage::disk('private')->assertExists($job->result->path);

    $this->get(route('panel.studio.show', $job))->assertOk()->assertSee(__('studio.show.apply'));

    $this->post(route('panel.studio.apply', $job), ['track' => $this->track->ulid])->assertRedirect();

    expect($this->track->fresh()->audio_file_id)->toBe($job->result_media_id)
        ->and($job->fresh()->applied_at)->not->toBeNull();
});

it('keeps other users away from a studio job', function () {
    $job = app(StudioJobs::class)->master($this->user, $this->track, AudioJobKind::MasterBasic);
    $other = User::factory()->create();

    $this->actingAs($other)->get(route('panel.studio.show', $job))->assertNotFound();
    $this->actingAs($other)->post(route('panel.studio.apply', $job), ['track' => $this->track->ulid])->assertNotFound();
    $this->actingAs($other)
        ->post(route('panel.studio.master'), ['track' => $this->track->ulid, 'kind' => AudioJobKind::MasterBasic->value])
        ->assertNotFound();
});

it('does not apply a result to a release under review', function () {
    $job = app(StudioJobs::class)->master($this->user, $this->track, AudioJobKind::MasterBasic);
    $before = $this->track->audio_file_id;
    $this->release->forceFill(['status' => ReleaseStatus::InReview])->save();

    $this->actingAs($this->user)
        ->post(route('panel.studio.apply', $job), ['track' => $this->track->ulid])
        ->assertSessionHasErrors('studio');

    expect($this->track->fresh()->audio_file_id)->toBe($before);
});

it('keeps paid AI mastering closed until it is configured', function () {
    $this->actingAs($this->user)
        ->post(route('panel.studio.master'), ['track' => $this->track->ulid, 'kind' => AudioJobKind::MasterAi->value])
        ->assertSessionHasErrors('studio');

    expect(AudioJob::query()->count())->toBe(0);
});

it('prepares an AI preview, takes payment through Polar and delivers the final master once', function () {
    enableAi();
    Http::fake(['sandbox-api.polar.sh/v1/checkouts/' => Http::response(['id' => 'chk_s', 'url' => 'https://sandbox.polar.sh/checkout/chk_s'], 201)]);

    $this->actingAs($this->user)
        ->post(route('panel.studio.master'), ['track' => $this->track->ulid, 'kind' => AudioJobKind::MasterAi->value, 'style' => 'TRAP', 'loudness' => 'HIGH'])
        ->assertRedirect();

    $job = AudioJob::query()->sole();
    expect($job->status)->toBe(AudioJobStatus::PreviewReady)
        ->and($job->musical_style)->toBe('TRAP')
        ->and($job->preview_media_id)->not->toBeNull()
        ->and($job->result_media_id)->toBeNull();

    $this->post(route('panel.studio.checkout', $job))->assertRedirect('https://sandbox.polar.sh/checkout/chk_s');
    Http::assertSent(fn ($request): bool => $request['products'] === ['prod_master'] && $request['metadata']['audio_job'] === $job->ulid);

    $processor = app(PolarWebhookProcessor::class);
    $processor->handle('evt_1', paidOrderEvent($this->user, $job));
    $processor->handle('evt_2', paidOrderEvent($this->user, $job, 'ord_studio_2'));

    $job->refresh();
    expect($job->status)->toBe(AudioJobStatus::Done)
        ->and($job->paid_at)->not->toBeNull()
        ->and($job->order_id)->not->toBeNull()
        ->and($job->result_media_id)->not->toBeNull()
        ->and(app(AiAudioService::class)->finals)->toBe(1);
});

it('ignores a payment whose order belongs to another user', function () {
    enableAi();
    $job = app(StudioJobs::class)->master($this->user, $this->track, AudioJobKind::MasterAi, 'POP', 'MEDIUM');
    $other = User::factory()->create();

    app(PolarWebhookProcessor::class)->handle('evt_x', paidOrderEvent($other, $job));

    expect($job->fresh()->status)->toBe(AudioJobStatus::PreviewReady)
        ->and($job->fresh()->paid_at)->toBeNull();
});

it('collects stems for a mix through chunked uploads and starts the preview', function () {
    enableAi();

    $this->actingAs($this->user)->post(route('panel.studio.mix'), ['style' => 'POP', 'loudness' => 'MEDIUM'])->assertRedirect();
    $job = AudioJob::query()->sole();
    expect($job->status)->toBe(AudioJobStatus::Draft);

    foreach (['vokal.wav', 'davul.wav'] as $name) {
        $bytes = wavBytes(3_000);
        $start = $this->postJson(route('panel.uploads.store'), [
            'job' => $job->ulid,
            'name' => $name,
            'size' => strlen($bytes),
            'fingerprint' => $name.':'.strlen($bytes),
        ])->assertCreated();

        $this->call('PATCH', $start->json('url'), [], [], [], [
            'HTTP_UPLOAD_OFFSET' => '0',
            'CONTENT_TYPE' => 'application/octet-stream',
            'HTTP_ACCEPT' => 'application/json',
        ], $bytes)->assertOk()->assertJson(['complete' => true]);
    }

    $stems = $job->stems()->with('media')->get();
    expect($stems)->toHaveCount(2)
        ->and($stems->every(fn ($stem) => $stem->media->validation_status === MediaStatus::Valid))->toBeTrue();

    $first = $stems->first();
    $this->put(route('panel.studio.stems.update', [$job, $first->media]), ['instrument_group' => 'VOCAL_GROUP', 'presence' => 'LEAD'])->assertRedirect();
    expect($first->fresh()->instrument_group)->toBe('VOCAL_GROUP');

    $this->post(route('panel.studio.start', $job))->assertRedirect();

    expect($job->fresh()->status)->toBe(AudioJobStatus::PreviewReady);

    // Ön izleme başladıktan sonra kanal eklenemez.
    $this->postJson(route('panel.uploads.store'), ['job' => $job->ulid, 'name' => 'bas.wav', 'size' => 100, 'fingerprint' => 'bas'])->assertForbidden();
});

it('needs at least two stems before a mix starts', function () {
    enableAi();
    $job = app(StudioJobs::class)->createMix($this->user, 'POP', 'MEDIUM');

    $this->actingAs($this->user)->post(route('panel.studio.start', $job))->assertSessionHasErrors('studio');

    expect($job->fresh()->status)->toBe(AudioJobStatus::Draft);
});

it('shows the studio page with tracks ready for mastering', function () {
    $this->actingAs($this->user)->get(route('panel.studio.index'))
        ->assertOk()
        ->assertSee($this->track->title)
        ->assertSee(__('studio.index.ai_off'));
});
