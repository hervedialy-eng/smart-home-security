<?php

namespace App\Models;

use App\Enums\SiteMode;
use App\Enums\SiteRole;
use Database\Factories\SiteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $timezone
 * @property SiteMode $mode
 * @property Carbon|null $mode_changed_at
 * @property int|null $mode_changed_by
 * @property-read int|null $cameras_count
 * @property-read int|null $devices_count
 */
#[Fillable(['name', 'timezone'])]
class Site extends Model
{
    /** @use HasFactory<SiteFactory> */
    use HasFactory;

    protected $attributes = [
        'mode' => 'home',
        'timezone' => 'Africa/Abidjan',
    ];

    protected function casts(): array
    {
        return [
            'mode' => SiteMode::class,
            'mode_changed_at' => 'datetime',
        ];
    }

    /** @return BelongsToMany<User, $this, SiteMembership, 'pivot'> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(SiteMembership::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /** @return HasMany<Room, $this> */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    /** @return HasMany<Camera, $this> */
    public function cameras(): HasMany
    {
        return $this->hasMany(Camera::class);
    }

    /** @return HasMany<Device, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    /** @return HasMany<Event, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    public function addMember(User $user, SiteRole $role): void
    {
        $this->members()->syncWithoutDetaching([$user->id => ['role' => $role->value]]);
    }
}
