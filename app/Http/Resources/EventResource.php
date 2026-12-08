<?php

namespace App\Http\Resources;

use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Event */
class EventResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'site_id' => $this->site_id,
            'camera' => $this->whenLoaded('camera', fn () => [
                'id' => $this->camera->id,
                'name' => $this->camera->name,
            ]),
            'type' => $this->type,
            'label' => $this->label,
            'confidence' => $this->confidence,
            'started_at' => $this->started_at->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
            'review_status' => $this->review_status->value,
        ];
    }
}
