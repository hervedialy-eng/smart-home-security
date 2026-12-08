<?php

namespace App\Policies;

use App\Models\Camera;
use App\Models\User;

class CameraPolicy
{
    /**
     * Direct : profil autorisé à voir les images, et site hors confidentialité.
     */
    public function viewLive(User $user, Camera $camera): bool
    {
        return (bool) $user->roleOn($camera->site_id)?->canViewMedia()
            && $camera->site->mode->allowsLiveView();
    }
}
