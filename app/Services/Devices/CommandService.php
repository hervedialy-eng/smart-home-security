<?php

namespace App\Services\Devices;

use App\Enums\DeviceKind;
use App\Jobs\ExecuteDeviceCommand;
use App\Models\Command;
use App\Models\Device;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crée les commandes typées et les place dans la file critique.
 */
class CommandService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $parameters
     * @return array{0: Command, 1: bool} La commande et true si elle vient d'être créée.
     */
    public function request(
        User $actor,
        Device $device,
        string $action,
        array $parameters,
        string $idempotencyKey,
        bool $confirmed = false,
    ): array {
        $existing = Command::query()
            ->where('actor_id', $actor->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return [$existing, false];
        }

        $this->validate($device, $action, $parameters, $confirmed);

        $command = DB::transaction(function () use ($actor, $device, $action, $parameters, $idempotencyKey, $confirmed) {
            $command = Command::create([
                'site_id' => $device->site_id,
                'device_id' => $device->id,
                'actor_id' => $actor->id,
                'action' => $action,
                'parameters' => $parameters === [] ? null : $parameters,
                'idempotency_key' => $idempotencyKey,
                'confirmed_at' => $confirmed ? now() : null,
                'expires_at' => now()->addSeconds((int) config('smarthome.commands.ttl_seconds')),
            ]);

            $this->audit->record('command.requested', $command, [
                'device' => $device->entity_ref,
                'action' => $action,
            ], $device->site, $actor);

            return $command;
        });

        ExecuteDeviceCommand::dispatch($command->id)
            ->onQueue(config('smarthome.queues.critical'))
            ->afterCommit();

        return [$command, true];
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function validate(Device $device, string $action, array $parameters, bool $confirmed): void
    {
        if (! in_array($action, $device->kind->allowedActions(), true)) {
            throw ValidationException::withMessages([
                'action' => "Action « {$action} » non autorisée pour cet appareil.",
            ]);
        }

        if ($device->kind === DeviceKind::Siren && $action === 'turn_on') {
            if (! $confirmed) {
                throw ValidationException::withMessages([
                    'confirm' => 'La sirène exige une confirmation humaine explicite.',
                ]);
            }

            $max = (int) config('smarthome.commands.siren_max_seconds');
            $duration = $parameters['duration'] ?? null;

            if (! is_int($duration) || $duration < 1 || $duration > $max) {
                throw ValidationException::withMessages([
                    'parameters.duration' => "La durée de la sirène doit être comprise entre 1 et {$max} secondes.",
                ]);
            }
        }

        if (isset($parameters['brightness_pct'])) {
            $brightness = $parameters['brightness_pct'];

            if (! is_int($brightness) || $brightness < 0 || $brightness > 100) {
                throw ValidationException::withMessages([
                    'parameters.brightness_pct' => 'La luminosité doit être comprise entre 0 et 100.',
                ]);
            }
        }
    }
}
