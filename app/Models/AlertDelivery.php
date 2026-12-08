<?php

namespace App\Models;

use App\Enums\AlertDeliveryState;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Trace d'envoi d'une alerte à un membre, par canal.
 *
 * @property int $id
 * @property int $event_id
 * @property int $user_id
 * @property string $channel
 * @property AlertDeliveryState $state
 * @property string|null $error
 * @property Carbon|null $delivered_at
 * @property Carbon|null $acknowledged_at
 */
#[Fillable(['event_id', 'user_id', 'channel', 'state', 'error', 'delivered_at', 'acknowledged_at'])]
class AlertDelivery extends Model
{
    protected $attributes = ['state' => 'pending'];

    protected function casts(): array
    {
        return [
            'state' => AlertDeliveryState::class,
            'delivered_at' => 'datetime',
            'acknowledged_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
