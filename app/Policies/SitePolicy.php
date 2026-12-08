<?php

namespace App\Policies;

use App\Models\Site;
use App\Models\User;

class SitePolicy
{
    public function view(User $user, Site $site): bool
    {
        return $user->roleOn($site) !== null;
    }

    /**
     * Images, clips et direct. Refusé au profil maintenance.
     */
    public function viewMedia(User $user, Site $site): bool
    {
        return (bool) $user->roleOn($site)?->canViewMedia();
    }

    public function changeMode(User $user, Site $site): bool
    {
        return (bool) $user->roleOn($site)?->canControl();
    }

    public function administer(User $user, Site $site): bool
    {
        return (bool) $user->roleOn($site)?->canAdminister();
    }
}
