<?php

use App\Domain\Finance\ReportApproval;
use App\Domain\Finance\ReportImporter;
use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\ExchangeRate;
use App\Models\Release;
use App\Models\ReportMapping;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('private');
    Notification::fake();

    $this->admin = Admin::factory()->withRole(AdminRole::Finance)->create();
    $this->artist = User::factory()->create();
    planHistory($this->artist, '80.00', '2025-01-01');
    activePlan($this->artist);
    $this->release = Release::factory()->for($this->artist)->complete()->create();
    $this->track = $this->release->tracks()->first();
    $this->track->forceFill(['isrc' => 'TRABC2600001'])->save();

    ExchangeRate::query()->create(['period' => '2026-08', 'from_currency' => 'EUR', 'to_currency' => 'USD', 'rate' => '1.10']);

    $path = believeCsv([
        ['month' => '2026-08', 'isrc' => 'TRABC2600001', 'net' => '10,00', 'currency' => 'EUR', 'quantity' => 2500, 'platform' => 'Spotify'],
        ['month' => '2026-08', 'isrc' => 'TRABC2600001', 'net' => '2', 'currency' => 'USD', 'quantity' => 500, 'platform' => 'Apple Music'],
    ]);
    $import = app(ReportImporter::class)->upload($path, 'rapor.csv', ReportMapping::query()->where('is_default', true)->firstOrFail(), null, $this->admin);
    app(ReportApproval::class)->approve($import->refresh(), $this->admin);
});

it('summarises the year from approved reports', function () {
    $this->actingAs($this->artist)->get(route('panel.wrapped.show'))
        ->assertOk()
        ->assertSee('2026')
        ->assertSee('3.000')
        ->assertSee($this->track->title)
        ->assertSee('Spotify');
});

it('serves a shareable story image without earnings', function () {
    $response = $this->actingAs($this->artist)->get(route('panel.wrapped.image', 2026));

    $response->assertOk()->assertHeader('Content-Type', 'image/png');
    expect(substr($response->getContent(), 1, 3))->toBe('PNG');
});

it('shows an empty state without data and hides other users\' years', function () {
    $other = User::factory()->create();

    $this->actingAs($other)->get(route('panel.wrapped.show'))->assertOk()->assertSee(__('stats.wrapped.empty_title'));
    $this->actingAs($other)->get(route('panel.wrapped.image', 2026))->assertNotFound();
});
