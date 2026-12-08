<?php

namespace App\Enums;

/**
 * Machine d'état de l'incident (dossier technique, chapitre 08).
 */
enum EventReviewStatus: string
{
    case Detected = 'detected';
    case Notified = 'notified';
    case InReview = 'in_review';
    case Confirmed = 'confirmed';
    case FalseAlarm = 'false_alarm';
    case Ignored = 'ignored';
    case Closed = 'closed';
}
