<?php

namespace App\Jobs;

use App\Models\Event;
use App\Services\AuditLogger;
use App\Services\Frigate\MediaClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

/**
 * Demande à Frigate de conserver indéfiniment les fichiers d'une intrusion confirmée
 * (POST /api/events/<id>/retain). Sans cela, Frigate les effacerait à la fin de sa
 * propre durée de rétention, même s'ils sont « protégés » côté Laravel.
 */
class RetainEvidenceInFrigate implements ShouldQueue
{
    use Queueable;

    public int $tries = 10;

    /** @var list<int> */
    public array $backoff = [10, 30, 60, 300, 900];

    public function __construct(public readonly int $eventId) {}

    public function handle(MediaClient $frigate, AuditLogger $audit): void
    {
        $event = Event::query()->with(['media', 'site'])->find($this->eventId);

        if ($event === null || ! $event->evidence_protected) {
            return;
        }

        $pending = $event->media->whereNull('retained_at');
        $detections = $pending->map(fn ($media) => $media->detectionId())->filter()->unique();

        foreach ($detections as $detection) {
            if (! $frigate->retain($detection)) {
                // Nouvel essai : une preuve non conservée est un risque, jamais ignoré.
                throw new RuntimeException('Frigate n\'a pas confirmé la conservation.');
            }
        }

        foreach ($pending as $media) {
            $media->forceFill(['retained_at' => now()])->save();
        }

        $audit->record('evidence.retained', $event, ['detections' => $detections->count()], $event->site);
    }
}
