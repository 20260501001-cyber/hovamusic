<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kullanıcının webhook adresi. İmza sırrı şifreli saklanır. Art arda çok sayıda
 * başarısız gönderimden sonra adres kendiliğinden kapanır.
 */
#[Fillable(['url'])]
#[Hidden(['secret'])]
class ApiWebhook extends Model
{
    public const DISABLE_AFTER_FAILURES = 50;

    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'is_active' => 'boolean',
            'disabled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
