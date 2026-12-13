<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Promo\ReleasePost;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Release;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin paylaşım görseli: yayın kapağı, adı ve sanatçısıyla Instagram'a hazır PNG.
 */
class ReleasePostController extends Controller
{
    public function __invoke(Request $request, Release $release, string $format): Response
    {
        $admin = $request->user('admin');
        abort_unless($admin instanceof Admin && $admin->isReviewer(), 403);
        abort_unless(array_key_exists($format, ReleasePost::FORMATS), 404);

        $release->loadMissing(['cover', 'artists']);
        $png = app(ReleasePost::class)->render(
            $release->cover?->isValid() ? $release->cover->absolutePath() : null,
            (string) $release->title,
            $release->artistLine(),
            $format,
            (string) __('site.company.name'),
        );

        $name = Str::slug($release->artistLine().' '.$release->title, '-', 'tr') ?: 'hova';
        $disposition = $request->boolean('indir') ? 'attachment' : 'inline';

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => $disposition.'; filename="'.$name.'-'.$format.'.png"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
