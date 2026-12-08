<?php

namespace App\Enums;

/**
 * Profils d'accès (dossier technique, chapitre 09).
 */
enum SiteRole: string
{
    case Admin = 'admin';
    case Operator = 'operator';
    case Viewer = 'viewer';
    case Maintenance = 'maintenance';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur',
            self::Operator => 'Opérateur familial',
            self::Viewer => 'Lecteur',
            self::Maintenance => 'Maintenance',
        };
    }

    /**
     * Le profil maintenance voit l'état technique, sans images par défaut.
     */
    public function canViewMedia(): bool
    {
        return $this !== self::Maintenance;
    }

    public function canControl(): bool
    {
        return in_array($this, [self::Admin, self::Operator], true);
    }

    public function canAdminister(): bool
    {
        return $this === self::Admin;
    }
}
