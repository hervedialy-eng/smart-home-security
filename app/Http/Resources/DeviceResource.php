<?php

namespace App\Http\Resources;

use App\Models\Device;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Device */
class DeviceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'site_id' => $this->site_id,
            'kind' => $this->kind->value,
            'name' => $this->name,
            'reports_state' => $this->reports_state,
            'status' => $this->status,
            'allowed_actions' => $this->kind->allowedActions(),
        ];
    }
}
