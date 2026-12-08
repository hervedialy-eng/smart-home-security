<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    public function view(User $user, Event $event): bool
    {
        return (bool) $user->roleOn($event->site_id)?->canViewMedia();
    }

    /**
     * Qualifier un incident (confirmer, fausse alerte, clore) : profils de pilotage.
     */
    public function review(User $user, Event $event): bool
    {
        return (bool) $user->roleOn($event->site_id)?->canControl();
    }
}
