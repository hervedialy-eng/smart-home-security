<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CommandResource;
use App\Models\Command;
use App\Models\Device;
use App\Services\Devices\CommandService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CommandController extends Controller
{
    /**
     * Crée une commande. Réponse 202 : la commande est acceptée, pas exécutée.
     * L'en-tête Idempotency-Key évite tout doublon en cas de nouvelle tentative.
     */
    public function store(Request $request, Device $device, CommandService $commands): JsonResponse
    {
        Gate::authorize('command', $device);

        $validated = $request->validate([
            'action' => ['required', 'string', 'max:32'],
            'parameters' => ['nullable', 'array', 'max:5'],
            'confirm' => ['nullable', 'boolean'],
        ]);

        $key = (string) $request->header('Idempotency-Key');

        if (! preg_match('/^[A-Za-z0-9_-]{8,64}$/', $key)) {
            return response()->json([
                'message' => 'En-tête Idempotency-Key requis (8 à 64 caractères alphanumériques).',
                'errors' => ['idempotency_key' => ['Clé d\'idempotence invalide.']],
            ], 422);
        }

        [$command, $created] = $commands->request(
            $request->user(),
            $device,
            $validated['action'],
            $validated['parameters'] ?? [],
            $key,
            (bool) ($validated['confirm'] ?? false),
        );

        return (new CommandResource($command->refresh()))
            ->response()
            ->setStatusCode($created ? 202 : 200);
    }

    public function show(Command $command): CommandResource
    {
        Gate::authorize('view', $command);

        return new CommandResource($command);
    }
}
