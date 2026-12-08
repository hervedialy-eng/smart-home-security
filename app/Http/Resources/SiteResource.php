<?php

namespace App\Http\Resources;

use App\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Site */
class SiteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'timezone' => $this->timezone,
            'mode' => $this->mode->value,
            'mode_label' => $this->mode->label(),
            'mode_changed_at' => $this->mode_changed_at?->toIso8601String(),
            'role' => $request->user()?->roleOn($this->resource)?->value,
            'cameras_count' => $this->whenCounted('cameras'),
            'devices_count' => $this->whenCounted('devices'),
        ];
    }
}
