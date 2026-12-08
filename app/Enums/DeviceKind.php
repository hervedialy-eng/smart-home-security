<?php

namespace App\Enums;

enum DeviceKind: string
{
    case Light = 'light';
    case Plug = 'plug';
    case Siren = 'siren';
    case Tv = 'tv';
    case Speaker = 'speaker';
    case Sensor = 'sensor';

    /**
     * Actions autorisées par type d'appareil (liste blanche côté serveur).
     *
     * @return list<string>
     */
    public function allowedActions(): array
    {
        return match ($this) {
            self::Light => ['turn_on', 'turn_off'],
            self::Plug => ['turn_on', 'turn_off'],
            self::Siren => ['turn_on', 'turn_off'],
            self::Tv => ['turn_on', 'turn_off'],
            self::Speaker => ['play_media', 'stop', 'set_volume'],
            self::Sensor => [],
        };
    }

    /**
     * Domaine Home Assistant correspondant.
     */
    public function homeAssistantDomain(): string
    {
        return match ($this) {
            self::Light => 'light',
            self::Plug => 'switch',
            self::Siren => 'siren',
            self::Tv => 'remote',
            self::Speaker => 'media_player',
            self::Sensor => 'binary_sensor',
        };
    }
}
