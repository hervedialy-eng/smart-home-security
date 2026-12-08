<?php

namespace App\Policies;

use App\Models\Command;
use App\Models\User;

class CommandPolicy
{
    public function view(User $user, Command $command): bool
    {
        return $user->roleOn($command->site_id) !== null;
    }
}
