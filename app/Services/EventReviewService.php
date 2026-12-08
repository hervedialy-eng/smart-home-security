<?php

namespace App\Services;

use App\Enums\AlertDeliveryState;
use App\Enums\EventReviewStatus;
use App\Jobs\RetainEvidenceInFrigate;
use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Qualification humaine d'un incident. Une intrusion confirmée protège ses
 * médias : ils ne seront jamais purgés automatiquement.
 */
class EventReviewService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function review(User $actor, Event $event, EventReviewStatus $target, ?string $note = null): Event
    {
        return DB::transaction(function () use ($actor, $event, $target, $note) {
            $event = Event::query()->lockForUpdate()->findOrFail($event->id);
            $from = $event->review_status;

            if (! $from->canTransitionTo($target)) {
                throw ValidationException::withMessages([
                    'status' => "Passage de « {$from->label()} » à « {$target->label()} » non autorisé.",
                ]);
            }

            $event->forceFill([
                'review_status' => $target,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_note' => $note ?? $event->review_note,
            ])->save();

            if ($target === EventReviewStatus::Confirmed) {
                // Mémorisé sur l'incident : un clip arrivé plus tard sera lui aussi protégé.
                $event->forceFill(['evidence_protected' => true])->save();
                $event->media()->update(['protected' => true]);
                RetainEvidenceInFrigate::dispatch($event->id)
                    ->onQueue(config('smarthome.queues.media'))
                    ->afterCommit();
            }

            // L'incident est pris en charge : les alertes en attente sont acquittées.
            $event->alertDeliveries()
                ->whereIn('state', [AlertDeliveryState::Pending, AlertDeliveryState::Delivered])
                ->update(['state' => AlertDeliveryState::Acknowledged, 'acknowledged_at' => now()]);

            $this->audit->record('event.reviewed', $event, [
                'from' => $from->value,
                'to' => $target->value,
            ], $event->site, $actor);

            return $event;
        });
    }
}
