<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Spotify\SpotifyAccount;
use App\Domain\Spotify\SpotifyUnavailable;
use App\Filament\Pages\SpotifySettings;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Hova'nın Spotify hesabını bağlama (OAuth yetkilendirme kodu akışı).
 */
class SpotifyConnectController extends Controller
{
    public function redirect(Request $request, SpotifyAccount $account): RedirectResponse
    {
        $this->authorizeAdmin($request);
        abort_unless($account->isConfigured(), 404);

        $state = Str::random(40);
        $request->session()->put('spotify_oauth_state', $state);

        return redirect()->away($account->authorizeUrl(route('admin.spotify.callback'), $state));
    }

    public function callback(Request $request, SpotifyAccount $account, AuditLogger $audit): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $expected = $request->session()->pull('spotify_oauth_state');
        $back = redirect(SpotifySettings::getUrl());

        if (! is_string($expected) || ! hash_equals($expected, (string) $request->query('state'))) {
            return $back->with(['spotify_status' => 'Oturum doğrulanamadı, tekrar dene.', 'spotify_ok' => false]);
        }

        if ($request->filled('error') || ! $request->filled('code')) {
            return $back->with(['spotify_status' => 'Spotify bağlantısı iptal edildi.', 'spotify_ok' => false]);
        }

        try {
            $name = $account->connect((string) $request->query('code'), route('admin.spotify.callback'));
        } catch (SpotifyUnavailable $e) {
            return $back->with(['spotify_status' => 'Bağlanılamadı: '.$e->getMessage(), 'spotify_ok' => false]);
        }

        $audit->record('spotify.connected', changes: ['account' => ['new' => $name]]);

        return $back->with(['spotify_status' => 'Spotify hesabı bağlandı: '.$name, 'spotify_ok' => true]);
    }

    private function authorizeAdmin(Request $request): void
    {
        $admin = $request->user('admin');

        // Filament dışındaki bu adreslerde iki adımlı doğrulama kurulmuş olması da aranır.
        abort_unless($admin instanceof Admin && $admin->isSuperAdmin() && filled($admin->app_authentication_secret), 403);
    }
}
