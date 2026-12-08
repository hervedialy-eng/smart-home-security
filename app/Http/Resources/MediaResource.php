<?php

namespace App\Http\Resources;

use App\Models\Media;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Jamais d'URI Frigate : seul le lien relais authentifié est exposé.
 *
 * @mixin Media
 */
class MediaResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'label' => $this->kind->label(),
            'content_type' => $this->kind->contentType(),
            'url' => route('api.v1.media.show', $this->resource, false),
            'protected' => $this->protected,
            'retained' => $this->retained_at !== null,
            'expired' => $this->expired_at !== null,
            'retention_until' => $this->retention_until?->toIso8601String(),
        ];
    }
}
