<?php

namespace App\Policies;

use App\Models\TrackSplit;
use App\Models\User;

/**
 * Gelir paylaşımı: sahibi ya da alıcı bitirebilir; davete yalnızca e-postası eşleşen
 * hesap yanıt verebilir.
 */
class TrackSplitPolicy
{
    public function answer(User $user, TrackSplit $split): bool
    {
        return $split->isFor($user);
    }

    public function end(User $user, TrackSplit $split): bool
    {
        return $split->owner_id === $user->id || $split->recipient_id === $user->id;
    }
}
