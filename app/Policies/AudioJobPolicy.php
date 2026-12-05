<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\AudioJob;

/**
 * Stüdyo işleri adminde yalnızca izlenir (iade takibi): Süper Admin ve Finans.
 * Kullanıcı tarafındaki erişim StudioController'da sahiplikle denetlenir.
 */
class AudioJobPolicy
{
    public function viewAny(Admin $actor): bool
    {
        return $this->allowed($actor);
    }

    public function view(Admin $actor, AudioJob $job): bool
    {
        return $this->allowed($actor);
    }

    public function create(Admin $actor): bool
    {
        return false;
    }

    public function update(Admin $actor, AudioJob $job): bool
    {
        return false;
    }

    public function delete(Admin $actor, AudioJob $job): bool
    {
        return false;
    }

    public function deleteAny(Admin $actor): bool
    {
        return false;
    }

    private function allowed(Admin $actor): bool
    {
        return $actor->canManageFinance();
    }
}
