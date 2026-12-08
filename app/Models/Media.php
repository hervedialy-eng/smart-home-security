<?php

namespace App\Models;

use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Référence vers un fichier détenu par Frigate. Laravel ne stocke pas l'image :
 * il la relaie après contrôle d'accès (MediaController).
 *
 * @property int $id
 * @property int $event_id
 * @property MediaKind $kind
 * @property string $uri Chemin relatif de l'API Frigate, jamais une URL complète.
 * @property MediaStatus $status
 * @property bool $protected
 * @property Carbon|null $retention_until
 * @property Carbon|null $retained_at
 * @property Carbon|null $expired_at
 */
#[Fillable(['kind', 'uri', 'sha256', 'bytes', 'retention_until', 'protected', 'status'])]
class Media extends Model
{
    protected $attributes = ['status' => 'recording', 'protected' => false];

    protected function casts(): array
    {
        return [
            'kind' => MediaKind::class,
            'status' => MediaStatus::class,
            'protected' => 'boolean',
            'retention_until' => 'datetime',
            'retained_at' => 'datetime',
            'expired_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Identifiant de détection Frigate tiré de la référence « events/<id>/... ».
     */
    public function detectionId(): ?string
    {
        return preg_match('#^events/([A-Za-z0-9._-]{1,64})/#', $this->uri, $m) ? $m[1] : null;
    }
}
