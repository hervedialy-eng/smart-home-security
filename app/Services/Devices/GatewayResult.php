<?php

namespace App\Services\Devices;

final readonly class GatewayResult
{
    public function __construct(
        public bool $accepted,
        public ?string $error = null,
    ) {}

    public static function accepted(): self
    {
        return new self(true);
    }

    public static function rejected(string $error): self
    {
        return new self(false, $error);
    }
}
