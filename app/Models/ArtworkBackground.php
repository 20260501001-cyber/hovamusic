<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Kapak oluşturucuda kullanıcılara sunulan, admin'in yüklediği arka plan fotoğrafı.
 * Dosya özel diskte durur; kullanıcıya küçük resim ve kapak olarak sunulur.
 */
#[Fillable(['name', 'path', 'is_active', 'sort'])]
class ArtworkBackground extends Model
{
    use HasPublicUlid;

    public const DISK = 'private';

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function absolutePath(): ?string
    {
        $disk = Storage::disk(self::DISK);

        return $disk->exists($this->path) ? $disk->path($this->path) : null;
    }
}
