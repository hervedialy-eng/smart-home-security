<?php

namespace App\Http\Resources;

use App\Models\Event;
use App\Notifications\IntrusionAlert;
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
            'label_text' => IntrusionAlert::labelFor($this->label),
            'objects' => $this->objects ?? [],
            'zones' => $this->zones ?? [],
            'confidence' => $this->confidence,
            'started_at' => $this->started_at->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
            'review_status' => $this->review_status->value,
            'review_status_label' => $this->review_status->label(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'reviewer' => $this->whenLoaded('reviewer', fn () => $this->reviewer?->name),
            'review_note' => $this->review_note,
            'media' => MediaResource::collection($this->whenLoaded('media')),
        ];
    }
}
