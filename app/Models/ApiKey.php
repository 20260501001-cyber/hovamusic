<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Kullanıcının API anahtarı. Anahtarın kendisi saklanmaz; yalnızca SHA-256 özeti ve
 * panelde tanınması için ilk karakterleri tutulur. Anahtar bir kez, oluşturulurken gösterilir.
 */
#[Fillable(['name'])]
#[Hidden(['token_hash'])]
class ApiKey extends Model
{
    use HasPublicUlid;

    public const PREFIX = 'hova_';

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * Yeni anahtar üretir; düz metin anahtarı döndürür.
     *
     * @return array{0: self, 1: string}
     */
    public static function issue(User $user, string $name): array
    {
        $plain = self::PREFIX.Str::random(48);

        $key = new self(['name' => mb_substr(trim($name), 0, 80)]);
        $key->user()->associate($user);
        $key->forceFill([
            'token_prefix' => substr($plain, 0, 12),
            'token_hash' => self::hash($plain),
        ])->save();

        return [$key, $plain];
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }
}
