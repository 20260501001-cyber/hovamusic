<?php

use App\Http\Controllers\Admin\ReleaseArchiveController;
use App\Http\Controllers\Admin\ReleasePostController;
use App\Http\Controllers\Admin\ReleaseUploadController;
use App\Http\Controllers\Admin\SpotifyConnectController;
use App\Http\Controllers\Admin\TaxFormDownloadController;
use App\Http\Controllers\CookieConsentController;
use App\Http\Controllers\Dev\DevLoginController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\Panel\AccountController;
use App\Http\Controllers\Panel\ArtistController;
use App\Http\Controllers\Panel\ArtworkController;
use App\Http\Controllers\Panel\BillingProfileController;
use App\Http\Controllers\Panel\DashboardController;
use App\Http\Controllers\Panel\EarningsController;
use App\Http\Controllers\Panel\ExtrasController;
use App\Http\Controllers\Panel\NotificationController;
use App\Http\Controllers\Panel\PayoutMethodController;
use App\Http\Controllers\Panel\PlanController;
use App\Http\Controllers\Panel\PreferencesController;
use App\Http\Controllers\Panel\PrivacyController;
use App\Http\Controllers\Panel\ReleaseController;
use App\Http\Controllers\Panel\ReleaseRequestController;
use App\Http\Controllers\Panel\SplitController;
use App\Http\Controllers\Panel\StudioController;
use App\Http\Controllers\Panel\TaxFormController;
use App\Http\Controllers\Panel\UploadController;
use App\Http\Controllers\Panel\WithdrawalController;
use App\Http\Controllers\Panel\YearInReviewController;
use App\Http\Controllers\Site\ApiDocsController;
use App\Http\Controllers\Site\ArtistPageController;
use App\Http\Controllers\Site\BlogController;
use App\Http\Controllers\Site\ContactController;
use App\Http\Controllers\Site\FaqController;
use App\Http\Controllers\Site\NowPlayingController;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\PlatformsController;
use App\Http\Controllers\Site\PricingController;
use App\Http\Controllers\Site\ReleasePageController;
use App\Http\Controllers\Site\RobotsController;
use App\Http\Controllers\Site\SitemapController;
use App\Http\Controllers\Webhooks\PolarWebhookController;
use App\Http\Middleware\RestrictAdminIp;
use App\Providers\Filament\AdminPanelProvider;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('fiyatlar', PricingController::class)->name('pricing');
Route::get('nasil-calisir', [PageController::class, 'how'])->name('how');
Route::get('platformlar', PlatformsController::class)->name('platforms');
Route::get('sss', FaqController::class)->name('faq');
Route::get('blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('blog/kategori/{category:slug}', [BlogController::class, 'category'])->name('blog.category');
Route::get('blog/{slug}', [BlogController::class, 'show'])->where('slug', '[a-z0-9\-]+')->name('blog.show');
Route::get('hakkimizda', [PageController::class, 'about'])->name('about');
Route::get('iletisim', [ContactController::class, 'show'])->name('contact');
Route::post('iletisim', [ContactController::class, 'store'])->middleware('throttle:5,10')->name('contact.store');
Route::get('dinle/{release}', [ReleasePageController::class, 'show'])->name('release-page.show');
Route::post('dinle/{release}/haber-ver', [ReleasePageController::class, 'subscribe'])->middleware('throttle:10,10')->name('release-page.subscribe');
Route::get('sanatci/{artist}', ArtistPageController::class)->name('artist-page.show');
Route::get('api-belgeleri', ApiDocsController::class)->name('api-docs');
Route::get('simdi-calan', NowPlayingController::class)->middleware('throttle:30,1')->name('now-playing');
Route::get('sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('robots.txt', RobotsController::class)->name('robots');

// Ödeme sağlayıcısı webhook'u: oturum ve CSRF yok; imza denetimi denetleyicide.
Route::post('webhooks/polar', PolarWebhookController::class)
    ->withoutMiddleware(['web'])
    ->middleware('throttle:120,1')
    ->name('webhooks.polar');
Route::get('yasal/{slug}', LegalPageController::class)->name('legal.show');
Route::post('cerez-tercihleri', CookieConsentController::class)->middleware('throttle:20,1')->name('cookies.store');

Route::middleware(['auth', 'verified', 'account.active'])
    ->prefix('panel')
    ->name('panel.')
    ->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('hesap', [AccountController::class, 'show'])->name('account');
        Route::put('hesap/tercihler', [PreferencesController::class, 'update'])->name('account.preferences');

        Route::get('sanatcilar', ArtistController::class)->name('artists');

        Route::get('yayinlar', [ReleaseController::class, 'index'])->name('releases.index');
        Route::post('yayinlar', [ReleaseController::class, 'store'])->middleware('throttle:20,1')->name('releases.store');
        Route::get('yayinlar/{release}', [ReleaseController::class, 'show'])->name('releases.show');
        Route::get('yayinlar/{release}/duzenle/{step?}', [ReleaseController::class, 'edit'])->whereNumber('step')->name('releases.edit');
        Route::delete('yayinlar/{release}', [ReleaseController::class, 'destroy'])->name('releases.destroy');
        Route::post('yayinlar/{release}/talepler', [ReleaseRequestController::class, 'store'])->middleware('throttle:10,1')->name('releases.requests.store');

        Route::get('plan', [PlanController::class, 'index'])->name('plans.index');
        Route::get('plan/siparisler', [PlanController::class, 'orders'])->name('plans.orders');
        Route::post('plan/yonet', [PlanController::class, 'portal'])->middleware('throttle:10,1')->name('plans.portal');
        Route::get('plan/odeme/{checkout}', [PlanController::class, 'processing'])->name('plans.processing');
        Route::get('plan/{plan}', [PlanController::class, 'confirm'])->name('plans.confirm');
        Route::post('plan/{plan}/odeme', [PlanController::class, 'checkout'])->middleware('throttle:10,1')->name('plans.checkout');

        Route::get('kazanclar', [EarningsController::class, 'index'])->name('earnings.index');
        Route::get('kazanclar/csv', [EarningsController::class, 'export'])->middleware('throttle:10,1')->name('earnings.export');
        Route::get('para-cekme', [WithdrawalController::class, 'index'])->name('withdrawals.index');
        Route::post('para-cekme', [WithdrawalController::class, 'store'])->middleware('throttle:5,1')->name('withdrawals.store');
        Route::get('hesap/fatura-bilgileri', [BillingProfileController::class, 'edit'])->name('finance.profile');
        Route::put('hesap/fatura-bilgileri', [BillingProfileController::class, 'update'])->middleware('throttle:10,1')->name('finance.profile.update');
        Route::get('hesap/odeme-bilgileri', [PayoutMethodController::class, 'edit'])->name('finance.payout');
        Route::put('hesap/odeme-bilgileri', [PayoutMethodController::class, 'update'])->middleware('throttle:5,1')->name('finance.payout.update');
        Route::get('hesap/vergi-formu', [TaxFormController::class, 'create'])->name('tax-form.create');
        Route::post('hesap/vergi-formu', [TaxFormController::class, 'store'])->middleware('throttle:5,1')->name('tax-form.store');
        Route::get('hesap/vergi-formu/{taxForm}/pdf', [TaxFormController::class, 'download'])->name('tax-form.download');

        Route::post('hesap/veri-talepleri', [PrivacyController::class, 'store'])->middleware('throttle:5,1')->name('privacy.store');
        Route::get('hesap/veri-talepleri/{dataRequest}/indir', [PrivacyController::class, 'download'])->middleware('signed')->name('privacy.download');

        Route::get('bildirimler', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('bildirimler/okundu', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
        Route::get('bildirimler/{notification}', [NotificationController::class, 'open'])->whereUuid('notification')->name('notifications.open');
        Route::post('bildirimler/{notification}/okundu', [NotificationController::class, 'markRead'])->whereUuid('notification')->name('notifications.read');

        Route::get('ekstra-hizmetler', [ExtrasController::class, 'index'])->name('extras.index');
        Route::get('ekstra-hizmetler/api', [ExtrasController::class, 'api'])->name('extras.api');
        Route::post('ekstra-hizmetler/api/abone-ol', [ExtrasController::class, 'subscribe'])->middleware('throttle:10,1')->name('extras.api.subscribe');
        Route::post('ekstra-hizmetler/api/anahtarlar', [ExtrasController::class, 'storeKey'])->middleware('throttle:10,1')->name('extras.api.keys.store');
        Route::delete('ekstra-hizmetler/api/anahtarlar/{key}', [ExtrasController::class, 'revokeKey'])->name('extras.api.keys.destroy');
        Route::put('ekstra-hizmetler/api/webhook', [ExtrasController::class, 'saveWebhook'])->middleware('throttle:10,1')->name('extras.api.webhook.save');
        Route::post('ekstra-hizmetler/api/webhook/sir', [ExtrasController::class, 'rotateSecret'])->middleware('throttle:10,1')->name('extras.api.webhook.rotate');
        Route::post('ekstra-hizmetler/api/webhook/test', [ExtrasController::class, 'testWebhook'])->middleware('throttle:5,1')->name('extras.api.webhook.test');
        Route::delete('ekstra-hizmetler/api/webhook', [ExtrasController::class, 'deleteWebhook'])->name('extras.api.webhook.delete');

        Route::get('yil-ozeti/{year?}', [YearInReviewController::class, 'show'])->whereNumber('year')->name('wrapped.show');
        Route::get('yil-ozeti/{year}/gorsel.png', [YearInReviewController::class, 'image'])->whereNumber('year')->middleware('throttle:20,1')->name('wrapped.image');

        Route::get('paylasimlar', [SplitController::class, 'index'])->name('splits.index');
        Route::post('paylasimlar', [SplitController::class, 'store'])->middleware('throttle:10,1')->name('splits.store');
        Route::post('paylasimlar/{split}/kabul', [SplitController::class, 'accept'])->middleware('throttle:10,1')->name('splits.accept');
        Route::post('paylasimlar/{split}/ret', [SplitController::class, 'decline'])->middleware('throttle:10,1')->name('splits.decline');
        Route::post('paylasimlar/{split}/bitir', [SplitController::class, 'end'])->middleware('throttle:10,1')->name('splits.end');

        Route::get('kapak-olusturucu', [ArtworkController::class, 'index'])->name('artwork.index');
        Route::get('kapak-olusturucu/arka-plan/{background:ulid}', [ArtworkController::class, 'background'])->middleware('throttle:120,1')->name('artwork.background');
        Route::get('kapak-olusturucu/sablon/{template}', [ArtworkController::class, 'sample'])->middleware('throttle:60,1')->name('artwork.sample');
        Route::post('kapak-olusturucu/onizleme', [ArtworkController::class, 'preview'])->middleware('throttle:90,1')->name('artwork.preview');
        Route::post('kapak-olusturucu/indir', [ArtworkController::class, 'download'])->middleware('throttle:20,1')->name('artwork.download');
        Route::post('kapak-olusturucu/yayina', [ArtworkController::class, 'apply'])->middleware('throttle:10,1')->name('artwork.apply');
        Route::get('studyo', [StudioController::class, 'index'])->name('studio.index');
        Route::post('studyo/master', [StudioController::class, 'master'])->middleware('throttle:10,1')->name('studio.master');
        Route::post('studyo/mix', [StudioController::class, 'mix'])->middleware('throttle:10,1')->name('studio.mix');
        Route::get('studyo/{job}', [StudioController::class, 'show'])->name('studio.show');
        Route::post('studyo/{job}/baslat', [StudioController::class, 'start'])->middleware('throttle:10,1')->name('studio.start');
        Route::post('studyo/{job}/odeme', [StudioController::class, 'checkout'])->middleware('throttle:10,1')->name('studio.checkout');
        Route::post('studyo/{job}/uygula', [StudioController::class, 'apply'])->middleware('throttle:10,1')->name('studio.apply');
        Route::put('studyo/{job}/kanal/{media}', [StudioController::class, 'updateStem'])->name('studio.stems.update');
        Route::delete('studyo/{job}/kanal/{media}', [StudioController::class, 'destroyStem'])->name('studio.stems.destroy');

        Route::middleware('throttle:uploads')->group(function (): void {
            Route::post('yuklemeler', [UploadController::class, 'store'])->name('uploads.store');
            Route::get('yuklemeler/{upload}', [UploadController::class, 'show'])->name('uploads.show');
            Route::patch('yuklemeler/{upload}', [UploadController::class, 'update'])->name('uploads.update');
            Route::delete('yuklemeler/{upload}', [UploadController::class, 'destroy'])->name('uploads.destroy');
        });
    });

Route::post('goruntuleme/bitir', ImpersonationController::class)->name('impersonation.end');

// Yalnızca local: ekran görüntüsü komutunun demo oturumu (imzalı adres).
if (app()->environment('local')) {
    Route::get('_yerel/giris/{user}', DevLoginController::class)->middleware('signed')->name('dev.login');
    Route::view('_yerel/og', 'dev.og')->name('dev.og');
}

// Özel diskteki dosyalar: imzalı ve süreli adres, sahibi ya da inceleme yapan admin.
Route::get('medya/{media}', MediaController::class)
    ->middleware(['signed', 'auth:web,admin'])
    ->name('media.show');

// Hova'nın Spotify hesabını bağlama (Süper Admin).
Route::prefix(AdminPanelProvider::path())
    ->middleware([RestrictAdminIp::class, 'auth:admin'])
    ->name('admin.')
    ->group(function (): void {
        Route::get('spotify/baglan', [SpotifyConnectController::class, 'redirect'])->middleware('throttle:10,1')->name('spotify.connect');
        Route::get('spotify/geri-donus', [SpotifyConnectController::class, 'callback'])->middleware('throttle:10,1')->name('spotify.callback');
        Route::get('paylasim-gorseli/{release:ulid}/{format}', ReleasePostController::class)->middleware('throttle:60,1')->name('release-post');
        Route::middleware('throttle:uploads')->group(function (): void {
            Route::post('yuklemeler', [ReleaseUploadController::class, 'store'])->name('release-uploads.store');
            Route::get('yuklemeler/{upload}', [ReleaseUploadController::class, 'show'])->name('release-uploads.show');
            Route::patch('yuklemeler/{upload}', [ReleaseUploadController::class, 'update'])->name('release-uploads.update');
            Route::delete('yuklemeler/{upload}', [ReleaseUploadController::class, 'destroy'])->name('release-uploads.destroy');
        });
    });

// Admin indirmeleri: Filament dışında, aynı admin yolu altında, imzalı ve süreli.
Route::prefix(AdminPanelProvider::path())
    ->middleware([RestrictAdminIp::class, 'auth:admin', 'signed'])
    ->name('admin.')
    ->group(function (): void {
        Route::get('indir/yayin/{release}', ReleaseArchiveController::class)->name('releases.archive');
        Route::get('indir/vergi-formu/{taxForm}', TaxFormDownloadController::class)->name('tax-forms.download');
    });
