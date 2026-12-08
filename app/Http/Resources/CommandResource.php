<?php

namespace App\Http\Resources;

use App\Models\Command;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Command */
class CommandResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'device_id' => $this->device_id,
            'action' => $this->action,
            'parameters' => $this->parameters,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'result' => $this->result,
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'executed_at' => $this->executed_at?->toIso8601String(),
            'expires_at' => $this->expires_at->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
