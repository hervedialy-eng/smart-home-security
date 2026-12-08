<?php

namespace App\Services\Mqtt;

/**
 * Publication simulée (tests, développement sans courtier).
 */
class FakePublisher implements Publisher
{
    /** @var list<array{topic: string, payload: string, retain: bool}> */
    public array $published = [];

    public function publish(string $topic, string $payload, bool $retain = false): void
    {
        $this->published[] = ['topic' => $topic, 'payload' => $payload, 'retain' => $retain];
    }
}
