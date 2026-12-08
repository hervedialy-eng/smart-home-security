<?php

namespace App\Jobs;

use App\Models\Device;
use App\Services\Devices\DeviceGateway;
use App\Services\Health\HealthRegistry;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Relève l'état réel des appareils dans Home Assistant (une requête pour tous).
 * Un appareil absent de Home Assistant est signalé « introuvable », jamais deviné.
 */
class SyncDeviceStates implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 60;

    public function handle(DeviceGateway $gateway, HealthRegistry $health): void
    {
        $states = $gateway->states();

        if ($states === null) {
            $health->report('home_assistant', false, 'Home Assistant injoignable');

            return;
        }

        $health->report('home_assistant', true);

        Device::query()->where('reports_state', true)->each(function (Device $device) use ($states) {
            $state = $states[$device->entity_ref] ?? null;

            $device->forceFill($state === null
                ? ['status' => 'missing']
                : ['status' => $state, 'last_seen_at' => now()])->save();
        });
    }
}
