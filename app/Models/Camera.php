<?php

namespace App\Models;

use App\Enums\CameraSource;
use Database\Factories\CameraFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $site_id
 * @property string $name
 * @property string|null $model
 * @property string $frigate_name
 * @property bool $enabled
 * @property CameraSource $source_type
 * @property string|null $source_url
 * @property string $status
 * @property Carbon|null $last_seen_at
 * @property array<string, bool>|null $frigate_desired
 * @property array<string, bool>|null $frigate_reported
 * @property Carbon|null $frigate_requested_at
 * @property Carbon|null $frigate_reported_at
 */
#[Fillable(['name', 'model', 'firmware', 'frigate_name', 'room_id', 'enabled', 'source_type', 'source_url'])]
class Camera extends Model
{
    /** @use HasFactory<CameraFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $hidden = ['source_url'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'enabled' => true,
        'source_type' => 'test',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'source_type' => CameraSource::class,
            'source_url' => 'encrypted',
            'last_seen_at' => 'datetime',
            'frigate_desired' => 'array',
            'frigate_reported' => 'array',
            'frigate_requested_at' => 'datetime',
            'frigate_reported_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /**
     * État de synchronisation avec Frigate : « synced » seulement quand chaque
     * fonction demandée a été confirmée par un message d'état de Frigate.
     */
    public function frigateSyncState(): string
    {
        if ($this->frigate_desired === null) {
            return 'unknown';
        }

        $reported = $this->frigate_reported ?? [];

        foreach ($this->frigate_desired as $feature => $wanted) {
            if (! array_key_exists($feature, $reported)) {
                return 'pending';
            }

            if ($reported[$feature] !== $wanted) {
                return 'mismatch';
            }
        }

        return 'synced';
    }

    /**
     * Adresse du flux affichable : le mot de passe éventuel est masqué.
     */
    public function maskedSourceUrl(): ?string
    {
        return $this->source_url === null ? null : self::maskUrl($this->source_url);
    }

    public static function maskUrl(string $url): string
    {
        // Gourmand jusqu'au dernier « @ » avant le chemin : tout le mot de passe est masqué.
        return (string) preg_replace('#^([a-z][a-z0-9+.-]*://)([^:@/]*):[^/]*@#i', '$1$2:••••@', $url);
    }

    /** @return HasMany<Event, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /** @return HasMany<Zone, $this> */
    public function zones(): HasMany
    {
        return $this->hasMany(Zone::class);
    }
}
