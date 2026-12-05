<?php

namespace App\Http\Controllers\Site;

use App\Domain\Legal\LegalDocuments;
use App\Domain\ReleasePages\ReleasePageCover;
use App\Enums\ReleaseStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Site\SubscribeReleaseRequest;
use App\Models\Release;
use App\Models\ReleaseSubscriber;
use App\Support\Seo\SeoFactory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

/**
 * Yayının herkese açık sayfası: kapak, parça listesi, mağaza bağlantıları ve
 * Spotify oynatıcısı. Yayın tarihinden önce dinleyiciler "yayınlanınca haber ver"
 * diyebilir; bildirim hova:release-notify ile yayın yayına girince gönderilir.
 */
class ReleasePageController extends Controller
{
    public function show(Release $release, SeoFactory $seoFactory, ReleasePageCover $covers, LegalDocuments $documents): View
    {
        abort_unless($release->hasPublicPage(), 404);

        $release->load(['cover', 'artists.artist', 'tracks' => fn ($query) => $query->orderBy('position'), 'storeLinks.platform']);
        $live = $release->status === ReleaseStatus::Live;
        $artist = $release->artistLine();
        $coverUrl = $covers->url($release);

        $seo = $seoFactory->make(
            trim($release->displayTitle().($artist !== '' ? ' — '.$artist : '')),
            __('site.release_page.description', ['title' => $release->displayTitle(), 'artist' => $artist ?: 'Hova Music']),
        );
        $seo->canonical = route('release-page.show', $release);
        $seo->ogImage = $coverUrl;
        $seo->ogType = 'music.album';
        $seo->noindex = ! $live;
        $seo->breadcrumbs = [];

        return view('site.release-page', [
            'seo' => $seo,
            'release' => $release,
            'live' => $live,
            'artist' => $artist,
            'coverUrl' => $coverUrl,
            'storeLinks' => $live
                ? $release->storeLinks->sortBy(fn ($link) => [$link->platform->sort, $link->platform->name])->values()
                : collect(),
            'spotifyEmbed' => $this->spotifyEmbed($release),
            'privacyUrl' => $documents->urlFor('kvkk-aydinlatma'),
        ]);
    }

    public function subscribe(SubscribeReleaseRequest $request, Release $release): RedirectResponse
    {
        abort_unless($release->hasPublicPage() && $release->status !== ReleaseStatus::Live, 404);

        $email = Str::lower(trim((string) $request->validated('email')));

        ReleaseSubscriber::query()->firstOrCreate(
            ['release_id' => $release->id, 'email_hash' => ReleaseSubscriber::hash($email)],
            ['email' => $email, 'consented_at' => now()],
        );

        return redirect()->route('release-page.show', $release)->with('flash', __('site.release_page.subscribed'));
    }

    private function spotifyEmbed(Release $release): ?string
    {
        $id = (string) $release->spotify_album_id;

        return preg_match('/^[A-Za-z0-9]{22}$/', $id) === 1 ? 'https://open.spotify.com/embed/album/'.$id : null;
    }
}
