<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Yayın sayfasından "yayınlanınca haber ver" diyen dinleyici. Bildirimden sonra silinir.
 */
#[Fillable(['release_id', 'email', 'email_hash', 'consented_at'])]
#[Hidden(['email'])]
class ReleaseSubscriber extends Model
{
    protected function casts(): array
    {
        return [
            'email' => 'encrypted',
            'consented_at' => 'datetime',
        ];
    }

    public static function hash(string $email): string
    {
        return hash('sha256', Str::lower(trim($email)));
    }

    /**
     * @return BelongsTo<Release, $this>
     */
    public function release(): BelongsTo
    {
        return $this->belongsTo(Release::class);
    }
}
