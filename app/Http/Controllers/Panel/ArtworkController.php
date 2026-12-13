<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Media\CoverProcessor;
use App\Domain\Media\CoverRejected;
use App\Domain\Plans\PlanGate;
use App\Domain\Promo\ArtworkBackgrounds;
use App\Domain\Promo\ArtworkMaker;
use App\Domain\Releases\ReleaseValidator;
use App\Enums\ReleaseStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\ArtworkRequest;
use App\Models\ArtworkBackground;
use App\Models\Release;
use App\Support\Images\Graphic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Kapak oluşturucu: sanatçı ve yayın adıyla hazır şablonlardan 3000×3000 kapak.
 * İndirilebilir ya da düzenlenebilir bir yayına doğrudan kapak yapılabilir.
 */
class ArtworkController extends Controller
{
    public const PREVIEW_SIZE = 720;

    public function index(Request $request): View
    {
        $user = $request->user();
        $releases = $this->editableReleases($request);
        $selected = $releases->firstWhere('ulid', $request->query('yayin'));

        return view('panel.artwork.index', [
            'releases' => $releases,
            'selected' => $selected,
            'defaults' => [
                'title' => $selected?->title ?? '',
                'artist' => $selected?->artistLine() ?: ($user->artists()->value('name') ?? ''),
                'template' => 'cinema',
                'background' => 'sunset',
                'palette' => 'night',
            ],
            'photoTemplates' => collect(ArtworkMaker::PHOTO_TEMPLATES)->mapWithKeys(fn (string $key): array => [$key => __('artwork.templates.'.$key)])->all(),
            'graphicTemplates' => collect(ArtworkMaker::GRAPHIC_TEMPLATES)->mapWithKeys(fn (string $key): array => [$key => __('artwork.templates.'.$key)])->all(),
            'backgrounds' => app(ArtworkBackgrounds::class)->options(),
            'palettes' => collect(ArtworkMaker::PALETTES)->keys()->mapWithKeys(fn (string $key): array => [$key => __('artwork.palettes.'.$key)])->all(),
        ]);
    }

    public function preview(ArtworkRequest $request, ArtworkMaker $maker): Response
    {
        return response($this->render($request, $maker, self::PREVIEW_SIZE), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Şablon seçicideki örnek küçük resim.
     */
    public function sample(string $template, ArtworkMaker $maker, ArtworkBackgrounds $backgrounds): Response
    {
        abort_unless(in_array($template, ArtworkMaker::TEMPLATES, true), 404);

        $sample = ArtworkMaker::SAMPLES[$template];
        $photo = in_array($template, ArtworkMaker::PHOTO_TEMPLATES, true);
        $jpeg = $maker->render(__('artwork.sample.title'), __('artwork.sample.artist'), $template, $photo ? 'night' : $sample, $photo ? $backgrounds->path($sample) : null, 240);

        return response($jpeg, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
    }

    /**
     * Kütüphanedeki arka planın küçük resmi.
     */
    public function background(ArtworkBackground $background): Response
    {
        abort_unless($background->is_active, 404);
        $path = $background->absolutePath();
        abort_if($path === null, 404);

        $thumb = Graphic::squareFromFile($path, 320);
        abort_if($thumb === null, 404);
        ob_start();
        imagejpeg($thumb, null, 82);

        return response((string) ob_get_clean(), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
    }

    public function download(ArtworkRequest $request, ArtworkMaker $maker): Response
    {
        $name = Str::slug($request->validated('artist').' '.$request->validated('title'), '-', 'tr') ?: 'kapak';

        return response($this->render($request, $maker, ArtworkMaker::SIZE), 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'attachment; filename="'.$name.'-3000.jpg"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Üretilen kapağı yayının kapağı yapar (yalnızca düzenlenebilir yayınlar).
     */
    public function apply(ArtworkRequest $request, ArtworkMaker $maker, CoverProcessor $covers, PlanGate $gate): RedirectResponse
    {
        $user = $request->user();
        $release = Release::query()->where('ulid', (string) $request->validated('release'))->first();

        if ($release === null || $user->cannot('update', $release)) {
            return back()->withInput()->withErrors(['release' => __('artwork.errors.release')]);
        }

        $allowed = $gate->canUpload($user);

        if (! $allowed->allowed) {
            return back()->withInput()->withErrors(['release' => (string) $allowed->reason]);
        }

        $path = tempnam(sys_get_temp_dir(), 'kapak');
        file_put_contents($path, $this->render($request, $maker, ArtworkMaker::SIZE));

        try {
            $media = $covers->store($user, $path, 'kapak.jpg');
        } catch (CoverRejected $rejected) {
            return back()->withInput()->withErrors(['release' => implode(' ', $rejected->errors)]);
        } finally {
            @unlink($path);
        }

        $previous = $release->cover;
        $release->forceFill(['cover_media_id' => $media->id])->save();

        if ($previous && ! Release::withTrashed()->where('cover_media_id', $previous->id)->exists()) {
            $previous->deleteWithFile();
        }

        return redirect()
            ->route('panel.releases.edit', ['release' => $release->ulid, 'step' => ReleaseValidator::STEP_COVER])
            ->with('flash', __('artwork.applied'));
    }

    private function render(ArtworkRequest $request, ArtworkMaker $maker, int $size): string
    {
        return $maker->render(
            (string) $request->validated('title'),
            (string) $request->validated('artist'),
            (string) $request->validated('template'),
            (string) $request->validated('palette'),
            $request->backgroundPath(),
            $size,
        );
    }

    /**
     * @return Collection<int, Release>
     */
    private function editableReleases(Request $request): Collection
    {
        return Release::query()
            ->where('user_id', $request->user()->id)
            ->whereIn('status', [ReleaseStatus::Draft, ReleaseStatus::NeedsChanges])
            ->with('artists')
            ->latest('id')
            ->limit(50)
            ->get();
    }
}
