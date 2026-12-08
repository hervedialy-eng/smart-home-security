<?php

namespace App\Models;

use App\Enums\SiteRole;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int $site_id
 * @property int $user_id
 * @property SiteRole $role
 */
class SiteMembership extends Pivot
{
    protected $table = 'site_user';

    public $incrementing = true;

    protected function casts(): array
    {
        return ['role' => SiteRole::class];
    }
}
