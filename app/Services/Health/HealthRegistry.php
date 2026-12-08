<?php

namespace App\Services\Health;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Signaux de vie déposés par les processus (consommateur MQTT, synchronisation
 * Home Assistant…) et lus par la supervision. Jamais de donnée sensible ici.
 */
class HealthRegistry
{
    public function report(string $component, bool $ok, ?string $detail = null): void
    {
        Cache::forever("health.signal.{$component}", [
            'ok' => $ok,
            'detail' => $detail,
            'at' => now()->getTimestamp(),
        ]);
    }

    public function heartbeat(string $component): void
    {
        $this->report($component, true);
    }

    /**
     * @return array{ok: bool, detail: string|null, at: Carbon}|null
     */
    public function signal(string $component): ?array
    {
        $value = Cache::get("health.signal.{$component}");

        if (! is_array($value) || ! isset($value['ok'], $value['at'])) {
            return null;
        }

        return [
            'ok' => (bool) $value['ok'],
            'detail' => isset($value['detail']) ? (string) $value['detail'] : null,
            'at' => Carbon::createFromTimestamp((int) $value['at']),
        ];
    }
}
