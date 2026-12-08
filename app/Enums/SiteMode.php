<?php

namespace App\Enums;

/**
 * Modes opérationnels d'un site (dossier technique, chapitre 01).
 */
enum SiteMode: string
{
    case Home = 'home';
    case Away = 'away';
    case Night = 'night';
    case Privacy = 'privacy';
    case Maintenance = 'maintenance';

    public function label(): string
    {
        return match ($this) {
            self::Home => 'Maison',
            self::Away => 'Absence',
            self::Night => 'Nuit',
            self::Privacy => 'Confidentialité',
            self::Maintenance => 'Maintenance',
        };
    }

    /**
     * La détection et l'enregistrement sont-ils armés dans ce mode ?
     */
    public function isArmed(): bool
    {
        return in_array($this, [self::Away, self::Night], true);
    }

    /**
     * En confidentialité, flux, analyse et tampon sont suspendus,
     * et l'accès au direct est bloqué.
     */
    public function allowsLiveView(): bool
    {
        return $this !== self::Privacy;
    }

    /**
     * En maintenance, la dissuasion automatique est neutralisée.
     */
    public function allowsAutomaticDeterrence(): bool
    {
        return $this->isArmed();
    }

    /**
     * État attendu de Frigate pour chaque caméra du site. En confidentialité,
     * détection, enregistrement et captures sont coupés.
     *
     * @return array{detect: bool, recordings: bool, snapshots: bool}
     */
    public function frigateFeatures(): array
    {
        $on = $this !== self::Privacy;

        return ['detect' => $on, 'recordings' => $on, 'snapshots' => $on];
    }
}
