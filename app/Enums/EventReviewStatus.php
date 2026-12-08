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

    public function label(): string
    {
        return match ($this) {
            self::Detected => 'Détecté',
            self::Notified => 'Notifié',
            self::InReview => 'En cours de revue',
            self::Confirmed => 'Intrusion confirmée',
            self::FalseAlarm => 'Fausse alerte',
            self::Ignored => 'Ignoré',
            self::Closed => 'Clos',
        };
    }

    /**
     * Transitions qu'un opérateur peut demander depuis cet état.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Detected, self::Notified => [self::InReview, self::Confirmed, self::FalseAlarm, self::Ignored],
            self::InReview => [self::Confirmed, self::FalseAlarm, self::Ignored],
            self::Confirmed, self::FalseAlarm, self::Ignored => [self::Closed],
            self::Closed => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /**
     * Une revue humaine a-t-elle déjà eu lieu ? L'ingestion ne doit plus toucher au statut.
     */
    public function isReviewed(): bool
    {
        return ! in_array($this, [self::Detected, self::Notified], true);
    }
}
