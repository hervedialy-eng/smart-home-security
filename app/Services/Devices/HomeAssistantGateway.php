<?php

namespace App\Services\Devices;

use App\Models\Device;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Passerelle vers l'API REST de Home Assistant, joignable uniquement
 * sur le réseau Docker privé.
 */
class HomeAssistantGateway implements DeviceGateway
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $token,
        private readonly int $timeout = 5,
    ) {}

    public function send(Device $device, string $action, array $parameters = []): GatewayResult
    {
        $domain = $device->kind->homeAssistantDomain();

        try {
            $response = $this->client()->post(
                "/api/services/{$domain}/{$action}",
                // La cible autorisée est posée en dernier : aucun paramètre ne peut la remplacer.
                [...$parameters, 'entity_id' => $device->entity_ref],
            );
        } catch (ConnectionException) {
            return GatewayResult::rejected('home_assistant_unreachable');
        }

        return $response->successful()
            ? GatewayResult::accepted()
            : GatewayResult::rejected('home_assistant_http_'.$response->status());
    }

    public function state(Device $device): ?string
    {
        if (! $device->reports_state) {
            return null;
        }

        try {
            $response = $this->client()->get('/api/states/'.$device->entity_ref);
        } catch (ConnectionException) {
            return null;
        }

        return $response->successful() ? $response->json('state') : null;
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withToken((string) $this->token)
            ->acceptJson()
            ->timeout($this->timeout);
    }
}
