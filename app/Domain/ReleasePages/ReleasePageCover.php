<?php

namespace App\Domain\ReleasePages;

use App\Models\Release;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * Kapaklar özel diskte tutulur. Herkese açık yayın sayfası için küçük bir WebP
 * kopyası açık diske yazılır; dosya adı kapak dosyasına bağlı olduğundan kapak
 * değişince yeni kopya üretilir.
 */
class ReleasePageCover
{
    public const DISK = 'public';

    private const WIDTH = 720;

    public function url(Release $release): ?string
    {
        $cover = $release->cover;

        if ($cover === null || ! $cover->isValid()) {
            return null;
        }

        $path = "release-pages/{$release->ulid}-{$cover->ulid}.webp";
        $disk = Storage::disk(self::DISK);

        if (! $disk->exists($path)) {
            try {
                $image = ImageManager::usingDriver(GdDriver::class)->decodePath($cover->absolutePath())->scaleDown(width: self::WIDTH);
                $disk->put($path, (string) $image->encode(new WebpEncoder(quality: 82, strip: true)));
            } catch (Throwable $e) {
                Log::warning('Yayın sayfası kapağı üretilemedi.', ['release' => $release->ulid, 'error' => $e->getMessage()]);

                return null;
            }
        }

        return $disk->url($path);
    }
}
