<?php

namespace App\Models;

use App\Enums\DeviceKind;
use Database\Factories\DeviceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $site_id
 * @property DeviceKind $kind
 * @property string $name
 * @property string $entity_ref
 * @property bool $reports_state
 * @property string $status
 */
#[Fillable(['kind', 'name', 'entity_ref', 'reports_state', 'room_id'])]
class Device extends Model
{
    /** @use HasFactory<DeviceFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'kind' => DeviceKind::class,
            'reports_state' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** @return HasMany<Command, $this> */
    public function commands(): HasMany
    {
        return $this->hasMany(Command::class);
    }
}
