<?php

namespace App\Enums;

/**
 * Cycle de vie d'une commande. « Envoyée » ne signifie jamais « exécutée ».
 */
enum CommandStatus: string
{
    /** Créée, en attente de traitement par la file critique. */
    case Pending = 'pending';
    /** Transmise à la passerelle (Home Assistant), sans preuve d'exécution. */
    case Sent = 'sent';
    /** Exécution confirmée par un retour d'état réel de l'appareil. */
    case Executed = 'executed';
    /** La passerelle a refusé ou l'état observé ne correspond pas. */
    case Failed = 'failed';
    /** Délai dépassé avant envoi : jamais rejouée après une panne. */
    case Expired = 'expired';

    public function isFinal(): bool
    {
        return in_array($this, [self::Executed, self::Failed, self::Expired], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'En attente',
            self::Sent => 'Envoyée (état non confirmé)',
            self::Executed => 'Exécutée',
            self::Failed => 'Échec',
            self::Expired => 'Expirée',
        };
    }
}
