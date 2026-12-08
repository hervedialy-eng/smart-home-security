<?php

namespace App\Console\Commands;

use App\Services\Frigate\MessageHandler;
use App\Services\Health\HealthRegistry;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\Exceptions\MqttClientException;
use PhpMqtt\Client\MqttClient;
use Throwable;

/**
 * Consommateur MQTT longue durée : reçoit les revues Frigate et les met en file.
 * Session persistante (clean session désactivée) et QoS 1 : les messages publiés
 * pendant un redémarrage sont remis à la reconnexion.
 */
#[Signature('app:frigate-listen')]
#[Description('Écoute les événements Frigate sur MQTT et les met en file pour ingestion')]
class FrigateListen extends Command
{
    public function handle(MessageHandler $handler, HealthRegistry $health): int
    {
        $config = config('smarthome.mqtt');

        if (blank($config['password'])) {
            $this->error('MQTT_PASSWORD manquant : connexion anonyme refusée.');

            return self::FAILURE;
        }

        $client = new MqttClient($config['host'], $config['port'], $config['client_id'], MqttClient::MQTT_3_1_1);

        $settings = (new ConnectionSettings)
            ->setUsername($config['username'])
            ->setPassword($config['password'])
            ->setKeepAliveInterval(30)
            ->setConnectTimeout(10)
            ->setReconnectAutomatically(true)
            ->setMaxReconnectAttempts(10)
            ->setDelayBetweenReconnectAttempts(3000);

        $this->trap([SIGTERM, SIGINT], fn () => $client->interrupt());

        try {
            $client->connect($settings, false);

            $prefix = $config['topic_prefix'];

            $topics = [
                "{$prefix}/reviews",
                "{$prefix}/available",
                // États réels des fonctions pilotées par le mode du site.
                "{$prefix}/+/detect/state",
                "{$prefix}/+/recordings/state",
                "{$prefix}/+/snapshots/state",
            ];

            foreach ($topics as $topic) {
                $client->subscribe($topic, function (string $topic, string $message) use ($handler) {
                    try {
                        $handler->handle($topic, $message);
                    } catch (Throwable $e) {
                        // Un message défectueux ne doit jamais arrêter le consommateur.
                        report($e);
                    }
                }, MqttClient::QOS_AT_LEAST_ONCE);
            }

            // Signe de vie pour la supervision, toutes les 30 secondes.
            $lastBeat = 0.0;
            $client->registerLoopEventHandler(function () use ($health, &$lastBeat) {
                if (microtime(true) - $lastBeat >= 30) {
                    $health->heartbeat('mqtt_listener');
                    $lastBeat = microtime(true);
                }
            });

            $this->info("Connecté à {$config['host']}:{$config['port']}, écoute de {$prefix}/reviews.");

            $client->loop(true);
            $client->disconnect();
        } catch (MqttClientException $e) {
            // Le superviseur (Docker) relance le processus.
            $this->error('MQTT : '.class_basename($e));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
