<?php

namespace App\Jobs;

use App\Enums\CommandStatus;
use App\Enums\DeviceKind;
use App\Models\Command;
use App\Services\AuditLogger;
use App\Services\Devices\DeviceGateway;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Exécute une commande : expiration, envoi, puis confirmation par l'état réel.
 */
class ExecuteDeviceCommand implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Une commande n'est jamais rejouée automatiquement : un seul essai. */
    public int $tries = 1;

    public int $timeout = 15;

    public function __construct(public readonly int $commandId) {}

    public function handle(DeviceGateway $gateway, AuditLogger $audit): void
    {
        $command = Command::with('device.site')->find($this->commandId);

        if ($command === null || $command->status !== CommandStatus::Pending) {
            return;
        }

        if ($command->isExpired()) {
            $command->update(['status' => CommandStatus::Expired]);
            $audit->record('command.expired', $command, site: $command->device->site);

            return;
        }

        $device = $command->device;
        $result = $gateway->send($device, $command->action, $command->parameters ?? []);

        if (! $result->accepted) {
            $command->update([
                'status' => CommandStatus::Failed,
                'result' => ['error' => $result->error],
            ]);
            $audit->record('command.failed', $command, ['error' => $result->error], $device->site);

            return;
        }

        $command->update(['status' => CommandStatus::Sent, 'sent_at' => now()]);

        $expected = match ($command->action) {
            'turn_on' => 'on',
            'turn_off' => 'off',
            default => null,
        };

        $observed = $expected === null ? null : $gateway->state($device);

        if ($observed !== null && $observed === $expected) {
            $command->update([
                'status' => CommandStatus::Executed,
                'executed_at' => now(),
                'result' => ['observed_state' => $observed],
            ]);
        } else {
            // Sans retour d'état (ex. télévision IR), la commande reste « envoyée ».
            $command->update(['result' => [
                'observed_state' => $observed,
                'note' => 'État non confirmé',
            ]]);
        }

        if ($device->kind === DeviceKind::Siren && $command->action === 'turn_on') {
            StopSiren::dispatch($device->id, $command->id)
                ->onQueue(config('smarthome.queues.critical'))
                ->delay(now()->addSeconds((int) ($command->parameters['duration'] ?? 1)));
        }

        $audit->record('command.'.$command->status->value, $command, site: $device->site);
    }
}
