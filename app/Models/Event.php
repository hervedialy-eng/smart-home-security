<?php

namespace App\Models;

use App\Enums\EventReviewStatus;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Événement de détection (alerte ou détection Frigate).
 *
 * @property int $id
 * @property int $site_id
 * @property int $camera_id
 * @property string $source_event_id
 * @property string $type
 * @property string|null $label
 * @property float|null $confidence
 * @property Carbon $started_at
 * @property Carbon|null $ended_at
 * @property EventReviewStatus $review_status
 * @property list<string>|null $objects
 * @property list<string>|null $zones
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_note
 * @property bool $evidence_protected
 */
#[Fillable(['camera_id', 'zone_id', 'source_event_id', 'type', 'label', 'objects', 'zones', 'confidence', 'started_at', 'ended_at'])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    protected $attributes = ['review_status' => 'detected', 'evidence_protected' => false];

    protected function casts(): array
    {
        return [
            'review_status' => EventReviewStatus::class,
            'evidence_protected' => 'boolean',
            'objects' => 'array',
            'zones' => 'array',
            'confidence' => 'float',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** @return BelongsTo<Camera, $this> */
    public function camera(): BelongsTo
    {
        return $this->belongsTo(Camera::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return HasMany<AlertDelivery, $this> */
    public function alertDeliveries(): HasMany
    {
        return $this->hasMany(AlertDelivery::class);
    }

    /** @return HasMany<Media, $this> */
    public function media(): HasMany
    {
        return $this->hasMany(Media::class);
    }
}
