<?php

namespace App\Models;

use App\Enums\SplitStatus;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Parça gelir paylaşımı: yayın sahibi, kazancının bir yüzdesini başka bir Hova
 * hesabına ayırır. Davet kabul edildikten sonra onaylanan raporlarda uygulanır.
 * Durum yalnızca TrackSplits servisiyle değişir.
 */
#[Fillable(['track_id', 'email', 'email_hash', 'share_pct'])]
#[Hidden(['email'])]
class TrackSplit extends Model
{
    use HasPublicUlid;

    protected function casts(): array
    {
        return [
            'email' => 'encrypted',
            'share_pct' => 'decimal:2',
            'status' => SplitStatus::class,
            'accepted_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public static function hash(string $email): string
    {
        return hash('sha256', Str::lower(trim($email)));
    }

    /**
     * @return BelongsTo<Track, $this>
     */
    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    /**
     * Davet bu kullanıcıya mı (e-posta eşleşmesi)?
     */
    public function isFor(User $user): bool
    {
        return $this->recipient_id === $user->id || ($this->recipient_id === null && hash_equals($this->email_hash, self::hash($user->email)));
    }
}
