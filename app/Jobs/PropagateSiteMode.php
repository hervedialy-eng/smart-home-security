<?php

namespace App\Jobs;

use App\Enums\SiteMode;
use App\Models\Camera;
use App\Models\Site;
use App\Services\AuditLogger;
use App\Services\Mqtt\Publisher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Envoie à Frigate l'état attendu pour le mode du site (détection, enregistrement,
 * captures). Le résultat réel est confirmé par les messages d'état de Frigate,
 * reçus par app:frigate-listen.
 */
class PropagateSiteMode implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [2, 5, 15, 30];

    public function __construct(public readonly int $siteId, public readonly SiteMode $mode) {}

    public function handle(Publisher $publisher, AuditLogger $audit): void
    {
        // Les caméras désactivées ne sont pas pilotées : Frigate ne les traite pas.
        $site = Site::query()->with(['cameras' => fn ($q) => $q->where('enabled', true)])->find($this->siteId);

        // Le mode a pu changer de nouveau : seul le dernier est propagé.
        if ($site === null || $site->mode !== $this->mode) {
            return;
        }

        $features = $this->mode->frigateFeatures();
        $prefix = config('smarthome.mqtt.topic_prefix');

        /** @var Camera $camera */
        foreach ($site->cameras as $camera) {
            $camera->forceFill([
                'frigate_desired' => $features,
                'frigate_requested_at' => now(),
            ])->save();

            foreach ($features as $feature => $enabled) {
                $publisher->publish("{$prefix}/{$camera->frigate_name}/{$feature}/set", $enabled ? 'ON' : 'OFF');
            }
        }

        $audit->record('frigate.mode_sent', $site, [
            'mode' => $this->mode->value,
            'cameras' => $site->cameras->count(),
            'features' => $features,
        ], $site);
    }
}
