<?php

namespace App\Models;

use App\Enums\MediaStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['kind', 'uri', 'sha256', 'bytes', 'retention_until', 'protected'])]
class Media extends Model
{
    protected function casts(): array
    {
        return [
            'status' => MediaStatus::class,
            'protected' => 'boolean',
            'retention_until' => 'datetime',
        ];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
