<?php

namespace App\Domain\Instagram;

use App\Models\InstagramPost;
use App\Support\Content\ContentCache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * Hesabın son gönderilerini yerel tabloya yansıtır: yeni gönderinin görseli indirilip
 * WebP'ye çevrilir, açıklaması değişen güncellenir, akıştan düşen (silinen ya da
 * eskiyen) gönderi görseliyle birlikte kaldırılır.
 */
class InstagramSync
{
    public const LIMIT = 9;

    private const IMAGE_WIDTH = 720;

    public function __construct(private readonly InstagramFeed $feed) {}

    /**
     * @return array{added: int, updated: int, removed: int, failed: int}
     *
     * @throws InstagramUnavailable
     */
    public function run(int $limit = self::LIMIT): array
    {
        $result = ['added' => 0, 'updated' => 0, 'removed' => 0, 'failed' => 0];
        $media = $this->feed->latest($limit);
        $kept = [];

        foreach ($media as $item) {
            $post = InstagramPost::query()->firstOrNew(['media_id' => $item->id]);
            $isNew = ! $post->exists;

            $post->fill([
                'media_type' => $item->type,
                'caption' => $item->caption,
                'permalink' => $item->permalink,
                'posted_at' => $item->postedAt,
            ]);

            if ($post->image_path === null || ! Storage::disk(InstagramPost::DISK)->exists($post->image_path)) {
                try {
                    $post->fill($this->storeImage($item));
                } catch (Throwable $e) {
                    $result['failed']++;
                    Log::warning('Instagram görseli alınamadı.', ['media' => $item->id, 'error' => $e->getMessage()]);

                    if ($isNew) {
                        continue;
                    }
                }
            }

            $kept[] = $item->id;

            if ($isNew) {
                $post->save();
                $result['added']++;
            } elseif ($post->isDirty()) {
                $post->save();
                $result['updated']++;
            }
        }

        // Boş yanıtta (geçici API sorunu) mevcut gönderiler korunur.
        if ($media === []) {
            return $result;
        }

        InstagramPost::query()
            ->whereNotIn('media_id', $kept)
            ->get()
            ->each(function (InstagramPost $post) use (&$result): void {
                if ($post->image_path) {
                    Storage::disk(InstagramPost::DISK)->delete($post->image_path);
                }

                $post->delete();
                $result['removed']++;
            });

        if ($result['added'] + $result['updated'] + $result['removed'] > 0) {
            ContentCache::flush();
        }

        return $result;
    }

    /**
     * @return array{image_path: string, image_width: int, image_height: int}
     */
    private function storeImage(InstagramMedia $item): array
    {
        $image = ImageManager::usingDriver(GdDriver::class)
            ->decodeBinary($this->feed->download($item->imageUrl))
            ->scaleDown(width: self::IMAGE_WIDTH);

        $path = InstagramPost::DIRECTORY.'/'.preg_replace('/[^A-Za-z0-9_]/', '', $item->id).'.webp';
        Storage::disk(InstagramPost::DISK)->put($path, (string) $image->encode(new WebpEncoder(quality: 80, strip: true)));

        return ['image_path' => $path, 'image_width' => $image->width(), 'image_height' => $image->height()];
    }
}
