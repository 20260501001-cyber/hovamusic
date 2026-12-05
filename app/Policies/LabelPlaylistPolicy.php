<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\LabelPlaylist;

/**
 * Hova playlist'leri: yalnızca Süper Admin.
 */
class LabelPlaylistPolicy
{
    public function viewAny(Admin $actor): bool
    {
        return $actor->isSuperAdmin();
    }

    public function view(Admin $actor, LabelPlaylist $playlist): bool
    {
        return $actor->isSuperAdmin();
    }

    public function create(Admin $actor): bool
    {
        return $actor->isSuperAdmin();
    }

    public function update(Admin $actor, LabelPlaylist $playlist): bool
    {
        return $actor->isSuperAdmin();
    }

    public function delete(Admin $actor, LabelPlaylist $playlist): bool
    {
        return $actor->isSuperAdmin();
    }

    public function deleteAny(Admin $actor): bool
    {
        return $actor->isSuperAdmin();
    }

    public function reorder(Admin $actor): bool
    {
        return $actor->isSuperAdmin();
    }
}
