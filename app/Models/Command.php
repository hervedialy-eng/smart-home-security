<?php

namespace App\Models;

use App\Enums\CommandStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Commande typée envoyée à un appareil (dossier technique, chapitre 06).
 *
 * @property int $id
 * @property string $public_id
 * @property int $site_id
 * @property int $device_id
 * @property int|null $actor_id
 * @property string $action
 * @property array<string, mixed>|null $parameters
 * @property string $idempotency_key
 * @property CommandStatus $status
 * @property array<string, mixed>|null $result
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $sent_at
 * @property Carbon|null $executed_at
 * @property Carbon $expires_at
 */
class Command extends Model
{
    use HasUlids;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'pending'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected function casts(): array
    {
        return [
            'status' => CommandStatus::class,
            'parameters' => 'array',
            'result' => 'array',
            'confirmed_at' => 'datetime',
            'sent_at' => 'datetime',
            'executed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /** @return BelongsTo<Device, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
