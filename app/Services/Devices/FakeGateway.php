<?php

namespace App\Services\Devices;

use App\Models\Device;

/**
 * Passerelle simulée pour le développement et les tests (flux et appareils fictifs).
 */
class FakeGateway implements DeviceGateway
{
    /** @var array<string, string> */
    public array $states = [];

    public bool $unreachable = false;

    /** @var list<array{entity: string, action: string, parameters: array<string, mixed>}> */
    public array $sent = [];

    public bool $reject = false;

    public bool $ignoreCommands = false;

    public function send(Device $device, string $action, array $parameters = []): GatewayResult
    {
        if ($this->reject) {
            return GatewayResult::rejected('simulated_rejection');
        }

        $this->sent[] = ['entity' => $device->entity_ref, 'action' => $action, 'parameters' => $parameters];

        if (! $this->ignoreCommands) {
            $this->states[$device->entity_ref] = match ($action) {
                'turn_on', 'play_media' => 'on',
                'turn_off', 'stop' => 'off',
                default => $this->states[$device->entity_ref] ?? 'unknown',
            };
        }

        return GatewayResult::accepted();
    }

    public function state(Device $device): ?string
    {
        if (! $device->reports_state) {
            return null;
        }

        return $this->states[$device->entity_ref] ?? 'off';
    }

    public function states(): ?array
    {
        return $this->unreachable ? null : $this->states;
    }
}
