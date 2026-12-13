<?php

use App\Enums\AdminRole;
use App\Filament\Pages\ReleasePostPage;
use App\Filament\Resources\ArtworkBackgrounds\ArtworkBackgroundResource;
use App\Models\Admin;
use App\Models\Release;
use Illuminate\Support\Facades\Storage;

it('makes Instagram posts for a release in every size', function () {
    $admin = Admin::factory()->withRole(AdminRole::ReviewEditor)->withMfa()->create();
    Storage::fake('private');
    $release = Release::factory()->complete()->create(['title' => 'coconat']);
    $cover = imagecreatetruecolor(3000, 3000);
    imagefilledrectangle($cover, 0, 0, 3000, 3000, imagecolorallocate($cover, 40, 160, 220));
    ob_start();
    imagejpeg($cover);
    Storage::disk('private')->put($release->cover->path, (string) ob_get_clean());

    $this->actingAs($admin, 'admin')
        ->get(ReleasePostPage::getUrl(['yayin' => $release->ulid]))
        ->assertOk()
        ->assertSee(route('admin.release-post', ['release' => $release->ulid, 'format' => 'square']), false);

    foreach (['square' => [1080, 1080], 'portrait' => [1080, 1350], 'story' => [1080, 1920]] as $format => $size) {
        $response = $this->actingAs($admin, 'admin')->get(route('admin.release-post', ['release' => $release->ulid, 'format' => $format]));

        $response->assertOk()->assertHeader('Content-Type', 'image/png');
        expect(array_slice(getimagesizefromstring($response->getContent()), 0, 2))->toBe($size);
    }

    $this->actingAs($admin, 'admin')
        ->get(route('admin.release-post', ['release' => $release->ulid, 'format' => 'square', 'indir' => 1]))
        ->assertHeader('Content-Disposition', 'attachment; filename="'.str($release->artistLine().' coconat')->slug('-', 'tr').'-square.png"');

    $this->actingAs($admin, 'admin')->get(route('admin.release-post', ['release' => $release->ulid, 'format' => 'yok']))->assertNotFound();
});

it('keeps the post maker to reviewers', function () {
    Storage::fake('private');
    $finance = Admin::factory()->withRole(AdminRole::Finance)->withMfa()->create();
    $release = Release::factory()->create();

    $this->actingAs($finance, 'admin')->get(ReleasePostPage::getUrl())->assertForbidden();
    $this->actingAs($finance, 'admin')->get(route('admin.release-post', ['release' => $release->ulid, 'format' => 'square']))->assertForbidden();
});

it('lets reviewers manage the background library', function () {
    $admin = Admin::factory()->withRole(AdminRole::ReviewEditor)->withMfa()->create();
    $finance = Admin::factory()->withRole(AdminRole::Finance)->withMfa()->create();

    $this->actingAs($admin, 'admin')->get(ArtworkBackgroundResource::getUrl())->assertOk()->assertSee('Kapak arka planları');
    $this->actingAs($finance, 'admin')->get(ArtworkBackgroundResource::getUrl())->assertForbidden();
});
