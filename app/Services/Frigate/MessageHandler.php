<?php

namespace App\Services\Frigate;

use App\Jobs\IngestFrigateReview;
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

    private function availability(string $payload): void
    {
        $state = in_array($payload, ['online', 'offline', 'stopped'], true) ? $payload : 'unknown';

        Cache::forever(self::AVAILABILITY_CACHE_KEY, ['state' => $state, 'at' => now()->toIso8601String()]);
    }
}
