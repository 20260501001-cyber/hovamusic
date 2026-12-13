<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\ArtworkBackground;

/**
 * Kapak arka planı kütüphanesi: Süper Admin ve İnceleme Editörü.
 */
class ArtworkBackgroundPolicy
{
    public function viewAny(Admin $actor): bool
    {
        return $actor->isReviewer();
    }

    public function view(Admin $actor, ArtworkBackground $background): bool
    {
        return $actor->isReviewer();
    }

    public function create(Admin $actor): bool
    {
        return $actor->isReviewer();
    }

    public function update(Admin $actor, ArtworkBackground $background): bool
    {
        return $actor->isReviewer();
    }

    public function delete(Admin $actor, ArtworkBackground $background): bool
    {
        return $actor->isReviewer();
    }

    public function deleteAny(Admin $actor): bool
    {
        return $actor->isReviewer();
    }
}
