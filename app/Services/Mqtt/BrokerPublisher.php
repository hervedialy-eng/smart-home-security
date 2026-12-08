<?php

namespace App\Services\Mqtt;

use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\MqttClient;
use RuntimeException;

/**
 * Publication QoS 1 sur Mosquitto, compte « laravel » (écriture limitée par l'ACL
 * à frigate/+/+/set et smarthome/#). Connexion courte, identifiant distinct du consommateur.
 */
class BrokerPublisher implements Publisher
{
    public function publish(string $topic, string $payload, bool $retain = false): void
    {
        $config = config('smarthome.mqtt');

        if (blank($config['password'])) {
            throw new RuntimeException('MQTT_PASSWORD manquant.');
        }

        $client = new MqttClient(
            $config['host'],
            $config['port'],
            $config['client_id'].'-pub-'.bin2hex(random_bytes(4)),
            MqttClient::MQTT_3_1_1,
        );

        $client->connect((new ConnectionSettings)
            ->setUsername($config['username'])
            ->setPassword($config['password'])
            ->setConnectTimeout(5), true);

        try {
            $client->publish($topic, $payload, MqttClient::QOS_AT_LEAST_ONCE, $retain);
            // Attend l'accusé PUBACK avant de rendre la main.
            $client->loop(true, true);
        } finally {
            $client->disconnect();
        }
    }
}
