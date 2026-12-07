<?php

use App\Http\Controllers\Api\V1\ArtistController;
use App\Http\Controllers\Api\V1\EarningsController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\ReferenceController;
use App\Http\Controllers\Api\V1\ReleaseController;
use App\Http\Controllers\Api\V1\TrackController;
use App\Http\Controllers\Api\V1\UploadController;
use Illuminate\Support\Facades\Route;

/*
| Hova Music API v1. Kimlik: "Authorization: Bearer hova_..." (Panel → Ekstra hizmetler → API).
| Belgeler: /api-belgeleri
*/
Route::prefix('v1')->name('api.')->middleware('api.key')->group(function (): void {
    Route::middleware('throttle:api')->group(function (): void {
        Route::get('me', MeController::class)->name('me');
        Route::get('reference', ReferenceController::class)->name('reference');

        Route::get('artists', [ArtistController::class, 'index'])->name('artists.index');
        Route::post('artists', [ArtistController::class, 'store'])->name('artists.store');
        Route::get('artists/{artist}', [ArtistController::class, 'show'])->name('artists.show');

        Route::get('releases', [ReleaseController::class, 'index'])->name('releases.index');
        Route::post('releases', [ReleaseController::class, 'store'])->name('releases.store');
        Route::get('releases/{release}', [ReleaseController::class, 'show'])->name('releases.show');
        Route::patch('releases/{release}', [ReleaseController::class, 'update'])->name('releases.update');
        Route::delete('releases/{release}', [ReleaseController::class, 'destroy'])->name('releases.destroy');
        Route::post('releases/{release}/cover', [ReleaseController::class, 'cover'])->name('releases.cover');
        Route::get('releases/{release}/validation', [ReleaseController::class, 'validation'])->name('releases.validation');
        Route::post('releases/{release}/submit', [ReleaseController::class, 'submit'])->name('releases.submit');

        Route::post('releases/{release}/tracks', [TrackController::class, 'store'])->name('tracks.store');
        Route::patch('tracks/{track}', [TrackController::class, 'update'])->name('tracks.update');
        Route::delete('tracks/{track}', [TrackController::class, 'destroy'])->name('tracks.destroy');
        Route::post('tracks/{track}/audio', [UploadController::class, 'store'])->name('uploads.store');
        Route::get('uploads/{upload}', [UploadController::class, 'show'])->name('uploads.show');

        Route::get('earnings/balance', [EarningsController::class, 'balance'])->name('earnings.balance');
        Route::get('earnings/stats', [EarningsController::class, 'stats'])->name('earnings.stats');
    });

    Route::patch('uploads/{upload}', [UploadController::class, 'update'])->middleware('throttle:api-uploads')->name('uploads.update');
});
