<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Ana sayfada gösterilen Instagram gönderisi. Görsel Instagram CDN adresleri süreli
 * olduğu için yerel diske kopyalanır; kayıtlar hova:instagram-sync ile güncellenir.
 */
#[Fillable(['media_id', 'media_type', 'caption', 'permalink', 'image_path', 'image_width', 'image_height', 'posted_at'])]
class InstagramPost extends Model
{
    public const DISK = 'public';

    public const DIRECTORY = 'instagram';

    protected function casts(): array
    {
        return [
            'posted_at' => 'immutable_datetime',
            'image_width' => 'integer',
            'image_height' => 'integer',
        ];
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk(self::DISK)->url($this->image_path) : null;
    }

    public function isVideo(): bool
    {
        return $this->media_type === 'VIDEO';
    }

    public function isAlbum(): bool
    {
        return $this->media_type === 'CAROUSEL_ALBUM';
    }

    /**
     * Kart başlığı: açıklamanın ilk satırı, etiketler atılarak.
     */
    public function headline(int $limit = 90): string
    {
        $firstLine = Str::of((string) $this->caption)->explode("\n")->first(fn (string $line): bool => trim($line) !== '') ?? '';
        $clean = Str::squish(preg_replace('/(^|\s)#[\p{L}\p{N}_]+/u', ' ', $firstLine) ?? '');

        return Str::limit($clean, $limit);
    }
}
