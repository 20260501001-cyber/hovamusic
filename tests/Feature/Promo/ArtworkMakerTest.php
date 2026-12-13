<?php

use App\Domain\Promo\ArtworkMaker;
use App\Enums\ReleaseStatus;
use App\Models\ArtworkBackground;
use App\Models\Release;
use App\Models\User;
use App\Support\Images\Graphic;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('private');
    $this->user = User::factory()->create();
    activePlan($this->user);
    $this->actingAs($this->user);
});

function artworkForm(array $overrides = []): array
{
    return [...['artist' => 'Deniz Yılmaz', 'title' => 'Gece Yarısı', 'template' => 'gradient', 'palette' => 'night'], ...$overrides];
}

it('draws every template in every palette', function () {
    $maker = app(ArtworkMaker::class);

    foreach (ArtworkMaker::TEMPLATES as $i => $template) {
        $palette = array_keys(ArtworkMaker::PALETTES)[$i % count(ArtworkMaker::PALETTES)];
        $jpeg = $maker->render('Çok Uzun Bir Yayın Adı Satırlara Bölünmeli', 'Ayşe Yılmaz feat. Mehmet Öz', $template, $palette, null, 300);

        expect(getimagesizefromstring($jpeg))->toMatchArray([0 => 300, 1 => 300, 'mime' => 'image/jpeg']);
    }
});

it('falls back to a font with Turkish letters for gothic titles', function () {
    expect(Graphic::fontFor('Hell Gate', 'gothic'))->toBe('gothic')
        ->and(Graphic::fontFor('Kirli Şehir', 'gothic'))->toBe('serif_black')
        ->and(app(ArtworkMaker::class)->render('Işık', 'Gölge', 'gothic', 'mono', resource_path('images/backgrounds/city.jpg'), 200))->not->toBeEmpty();
});

it('opens the maker with a draft release filled in', function () {
    $release = Release::factory()->for($this->user)->create(['title' => 'Yaz Sonu']);

    $this->get(route('panel.artwork.index', ['yayin' => $release->ulid]))
        ->assertOk()
        ->assertSee('Kapak oluşturucu')
        ->assertSee('value="Yaz Sonu"', false);

    $this->get(route('panel.artwork.sample', 'sun'))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get(route('panel.artwork.sample', 'yok'))->assertNotFound();
});

it('previews and downloads a 3000 px cover', function () {
    $preview = $this->post(route('panel.artwork.preview'), artworkForm(['template' => 'sun', 'palette' => 'ocean']));
    $preview->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect(getimagesizefromstring($preview->getContent())[0])->toBe(720);

    $download = $this->post(route('panel.artwork.download'), artworkForm([
        'template' => 'cinema',
        'photo' => UploadedFile::fake()->image('foto.jpg', 1200, 1200),
    ]));
    $download->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="deniz-yilmaz-gece-yarisi-3000.jpg"');
    expect(getimagesizefromstring($download->getContent()))->toMatchArray([0 => 3000, 1 => 3000]);

    $this->postJson(route('panel.artwork.preview'), artworkForm(['template' => 'yok', 'title' => '', 'background' => 'lib:01JZZZZZZZZZZZZZZZZZZZZZZZ']))
        ->assertUnprocessable()->assertJsonValidationErrors(['template', 'title', 'background']);
});

it('makes the cover of an editable release', function () {
    $release = Release::factory()->for($this->user)->create();

    $this->post(route('panel.artwork.apply'), artworkForm(['release' => $release->ulid]))
        ->assertRedirect(route('panel.releases.edit', ['release' => $release->ulid, 'step' => 2]));

    $cover = $release->fresh()->cover;
    expect($cover)->not->toBeNull()
        ->and($cover->width)->toBe(3000)
        ->and(Storage::disk('private')->exists($cover->path))->toBeTrue();
});

it('does not touch releases that are not editable or not yours', function () {
    $live = Release::factory()->for($this->user)->status(ReleaseStatus::Live)->create();
    $other = Release::factory()->create();

    foreach ([$live, $other] as $release) {
        $this->post(route('panel.artwork.apply'), artworkForm(['release' => $release->ulid]))
            ->assertSessionHasErrors('release');

        expect($release->fresh()->cover_media_id)->toBeNull();
    }
});

it('offers backgrounds from the admin library', function () {
    Storage::disk('private')->put('artwork-backgrounds/yagmur.jpg', file_get_contents(resource_path('images/backgrounds/city.jpg')));
    $background = ArtworkBackground::query()->create(['name' => 'Yağmur', 'path' => 'artwork-backgrounds/yagmur.jpg']);
    $hidden = ArtworkBackground::query()->create(['name' => 'Gizli', 'path' => 'artwork-backgrounds/yagmur.jpg', 'is_active' => false]);

    $this->get(route('panel.artwork.index'))->assertOk()->assertSee('Yağmur')->assertDontSee('Gizli')->assertSee('Gün batımı');
    $this->get(route('panel.artwork.background', $background->ulid))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get(route('panel.artwork.background', $hidden->ulid))->assertNotFound();

    $this->post(route('panel.artwork.preview'), artworkForm(['template' => 'headline', 'background' => 'lib:'.$background->ulid]))->assertOk();
    $this->postJson(route('panel.artwork.preview'), artworkForm(['template' => 'headline', 'background' => 'lib:'.$hidden->ulid]))
        ->assertJsonValidationErrors('background');
});
