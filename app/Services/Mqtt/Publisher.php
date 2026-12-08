<?php

namespace App\Services\Mqtt;

interface Publisher
{
    public function publish(string $topic, string $payload, bool $retain = false): void;
}
