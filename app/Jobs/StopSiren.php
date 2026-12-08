<?php

namespace App\Jobs;

use App\Models\Device;
use App\Services\AuditLogger;
use App\Services\Devices\DeviceGateway;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Arrêt automatique de la sirène à l'issue de la durée demandée.
 * Plusieurs tentatives : l'arrêt est une action de sûreté.
 */
class StopSiren implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [2, 5, 10, 30];

    public function __construct(
        public readonly int $deviceId,
        public readonly ?int $commandId = null,
    ) {}

    public function handle(DeviceGateway $gateway, AuditLogger $audit): void
    {
        $device = Device::with('site')->find($this->deviceId);

        if ($device === null) {
            return;
        }

        $result = $gateway->send($device, 'turn_off');

        if (! $result->accepted) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 30);

            return;
        }

        $audit->record('siren.auto_stopped', $device, ['command_id' => $this->commandId], $device->site);
    }
}
