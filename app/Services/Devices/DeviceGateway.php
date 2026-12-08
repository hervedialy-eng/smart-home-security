<?php

namespace App\Services\Devices;

use App\Models\Device;

interface DeviceGateway
{
    /**
     * Transmet l'action à l'appareil. Un succès signifie « envoyée », pas « exécutée ».
     *
     * @param  array<string, mixed>  $parameters
     */
    public function send(Device $device, string $action, array $parameters = []): GatewayResult;

    /**
     * Lit l'état réel de l'appareil, ou null s'il ne remonte pas d'état.
     */
    public function state(Device $device): ?string;

    /**
     * État de toutes les entités connues de la passerelle (entity_id => état),
     * ou null si elle est injoignable.
     *
     * @return array<string, string>|null
     */
    public function states(): ?array;
}
