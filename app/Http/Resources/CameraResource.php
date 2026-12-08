<?php

namespace App\Http\Resources;

use App\Models\Camera;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Aucune URL de flux ni identifiant caméra : le direct passe par un jeton court.
 *
 * @mixin Camera
 */
class CameraResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'site_id' => $this->site_id,
            'name' => $this->name,
            'model' => $this->model,
            'status' => $this->status,
            'last_seen_at' => $this->last_seen_at?->toIso8601String(),
        ];
    }
}
