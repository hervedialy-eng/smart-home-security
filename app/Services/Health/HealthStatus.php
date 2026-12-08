<?php

namespace App\Services\Health;

enum HealthStatus: string
{
    case Ok = 'ok';
    case Degraded = 'degraded';
    case Down = 'down';
    case Unknown = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::Ok => 'Opérationnel',
            self::Degraded => 'Dégradé',
            self::Down => 'En panne',
            self::Unknown => 'Inconnu',
        };
    }

    public function isProblem(): bool
    {
        return $this === self::Degraded || $this === self::Down;
    }
}
