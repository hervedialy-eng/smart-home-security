<?php

namespace App\Enums;

/**
 * Statut du fichier, indépendant du statut de l'incident.
 */
enum MediaStatus: string
{
    case Recording = 'recording';
    case Available = 'available';
    case Copied = 'copied';
    case Failed = 'failed';
    // Durée de conservation dépassée : le fichier a été (ou va être) effacé par Frigate.
    case Expired = 'expired';
}
