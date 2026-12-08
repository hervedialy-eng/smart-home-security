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
     * Paramètres autorisés par action (liste blanche) avec leur règle de validation.
     * Tout autre paramètre, notamment entity_id ou area_id, est refusé.
     *
     * @return array<string, list<string>>
     */
    public function allowedParameters(string $action): array
    {
        return match ([$this, $action]) {
            [self::Light, 'turn_on'] => ['brightness_pct' => ['integer', 'between:0,100']],
            [self::Siren, 'turn_on'] => ['duration' => ['required', 'integer', 'min:1']],
            [self::Speaker, 'set_volume'] => ['volume_level' => ['required', 'numeric', 'between:0,1']],
            default => [],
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
