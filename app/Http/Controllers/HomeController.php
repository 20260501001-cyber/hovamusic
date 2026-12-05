<?php

namespace App\Http\Controllers;

use App\Domain\Spotify\NowPlaying;
use App\Support\Content\PublicContent;
use App\Support\Seo\SeoFactory;
use App\Support\Settings;
use Illuminate\Contracts\View\View;

class HomeController extends Controller
{
    public function __invoke(SeoFactory $seo, PublicContent $content, Settings $settings): View
    {
        $meta = $seo->page('home');
        $meta->titleIsFull = true;
        $meta->breadcrumbs = [];

        foreach ($seo->siteSchemas() as $schema) {
            $meta->schema($schema);
        }

        return view('home', [
            'seo' => $meta,
            'plans' => $content->plans(),
            'platforms' => $content->platformNames(),
            'faqs' => $content->faqs(homeOnly: true),
            'posts' => $content->latestPosts(),
            'contactEmail' => (string) $settings->get('contact_email'),
            'instagramPosts' => $content->instagramPosts(),
            'instagramHandle' => (string) config('services.instagram.username'),
            'nowPlaying' => app(NowPlaying::class)->enabled(),
        ]);
    }
}
