<?php

namespace App\Services\Health;

final readonly class ComponentHealth
{
    public function __construct(
        public string $key,
        public string $name,
        public HealthStatus $status,
        public ?string $detail = null,
    ) {}

    /**
     * @return array{key: string, name: string, status: string, status_label: string, detail: string|null}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'name' => $this->name,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'detail' => $this->detail,
        ];
    }
}
