<?php

namespace App\Policies;

use App\Models\Device;
use App\Models\User;

class DevicePolicy
{
    public function view(User $user, Device $device): bool
    {
        return $user->roleOn($device->site_id) !== null;
    }

    public function command(User $user, Device $device): bool
    {
        return (bool) $user->roleOn($device->site_id)?->canControl();
    }
}
