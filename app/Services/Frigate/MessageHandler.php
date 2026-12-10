<?php

namespace App\Services\Frigate;

use App\Jobs\IngestFrigateReview;
use App\Jobs\PropagateSiteMode;
use App\Models\Camera;
use App\Models\Site;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use JsonException;

/**
 * Traite un message brut reçu du courtier. Le contenu est une donnée, jamais une
 * instruction : il est borné en taille, décodé strictement puis validé.
 */
class MessageHandler
{
    public const string AVAILABILITY_CACHE_KEY = 'frigate.availability';

    public function handle(string $topic, string $payload): void
    {
        $prefix = config('smarthome.mqtt.topic_prefix');

        if (strlen($payload) > config('smarthome.mqtt.max_payload_bytes')) {
            Log::warning('MQTT : message trop volumineux, ignoré.', ['topic' => $topic, 'bytes' => strlen($payload)]);

            return;
        }

        if ($topic === "{$prefix}/reviews") {
            $this->review($payload);
        } elseif ($topic === "{$prefix}/available") {
            $this->availability($payload);
        } elseif (preg_match('#^'.preg_quote($prefix, '#').'/([A-Za-z0-9_-]{1,64})/(detect|recordings|snapshots)/state$#', $topic, $m)) {
            $this->featureState($m[1], $m[2], $payload);
        }
    }

    private function review(string $payload): void
    {
        try {
            $decoded = json_decode($payload, true, 16, JSON_THROW_ON_ERROR);
            $message = ReviewMessage::fromPayload(is_array($decoded) ? $decoded : []);
        } catch (JsonException) {
            Log::warning('Frigate : message de revue non JSON, ignoré.');

            return;
        } catch (InvalidFrigateMessage $e) {
            Log::warning('Frigate : message de revue invalide, ignoré.', ['reason' => $e->getMessage()]);

            return;
        }

        IngestFrigateReview::dispatch($message)->onQueue(config('smarthome.queues.critical'));
    }

    /**
     * Frigate publie l'état réel de chaque fonction : c'est la preuve d'exécution.
     */
    private function featureState(string $camera, string $feature, string $payload): void
    {
        if (! in_array($payload, ['ON', 'OFF'], true)) {
            return;
        }

        $cameras = Camera::query()->where('frigate_name', $camera)->limit(2)->get();
        $model = $cameras->first();

        // Nom inconnu ou présent sur plusieurs sites : on ne devine pas.
        if ($model === null || $cameras->count() !== 1) {
            return;
        }
        $model->forceFill([
            'frigate_reported' => [...($model->frigate_reported ?? []), $feature => $payload === 'ON'],
            'frigate_reported_at' => now(),
        ])->save();
    }

    private function availability(string $payload): void
    {
        $state = in_array($payload, ['online', 'offline', 'stopped'], true) ? $payload : 'unknown';
        $previous = Cache::get(self::AVAILABILITY_CACHE_KEY);

        Cache::forever(self::AVAILABILITY_CACHE_KEY, ['state' => $state, 'at' => now()->toIso8601String()]);

        // Frigate (re)démarre avec les valeurs de son fichier de configuration : détection et
        // enregistrement actifs. On renvoie aussitôt le mode de chaque site (confidentialité…).
        if ($state === 'online' && (! is_array($previous) || ($previous['state'] ?? null) !== 'online')) {
            foreach (Site::query()->whereHas('cameras')->get() as $site) {
                PropagateSiteMode::dispatch($site->id, $site->mode)->onQueue(config('smarthome.queues.critical'));
            }
        }
    }
}
