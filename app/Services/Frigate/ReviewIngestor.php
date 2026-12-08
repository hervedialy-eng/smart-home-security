<?php

namespace App\Services\Frigate;

use App\Enums\EventReviewStatus;
use App\Enums\MediaKind;
use App\Enums\MediaStatus;
use App\Enums\SiteMode;
use App\Jobs\RetainEvidenceInFrigate;
use App\Jobs\SendEventAlert;
use App\Models\Camera;
use App\Models\Event;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Transforme un message « frigate/reviews » en événement, de façon idempotente :
 * rejouer un message ou le recevoir en double ne crée ni doublon ni seconde alerte.
 */
class ReviewIngestor
{
    public function ingest(ReviewMessage $message): IngestionOutcome
    {
        $matches = Camera::query()->with('site')->where('frigate_name', $message->camera)->limit(2)->get();

        // Un même nom sur deux sites : on refuse de deviner à quel foyer rattacher l'événement.
        if ($matches->count() > 1) {
            Log::error('Frigate : nom de caméra présent sur plusieurs sites, message ignoré.', ['camera' => $message->camera]);

            return IngestionOutcome::IgnoredAmbiguousCamera;
        }

        $camera = $matches->first();

        if ($camera === null) {
            Log::warning('Frigate : caméra inconnue, message ignoré.', ['camera' => $message->camera]);

            return IngestionOutcome::IgnoredUnknownCamera;
        }

        // En confidentialité, rien n'est conservé, même si Frigate tourne encore.
        if ($camera->site->mode === SiteMode::Privacy) {
            return IngestionOutcome::IgnoredPrivacyMode;
        }

        return DB::transaction(function () use ($message, $camera) {
            $event = Event::query()
                ->where('source_event_id', $message->reviewId)
                ->lockForUpdate()
                ->first();

            if ($event !== null && $event->ended_at !== null && ! $message->isEnd()) {
                // Message en retard après la fin : on ne revient pas en arrière.
                return IngestionOutcome::IgnoredAlreadyEnded;
            }

            $created = $event === null;
            $wasAlert = $event?->type === 'alert';

            $event ??= new Event;
            $event->forceFill([
                'site_id' => $camera->site_id,
                'camera_id' => $camera->id,
                'source_event_id' => $message->reviewId,
                // La sévérité ne fait que monter : une alerte ne redevient pas simple détection.
                'type' => $wasAlert ? 'alert' : $message->severity,
                'label' => $message->objects[0] ?? $event->label,
                'objects' => $this->merge($event->objects, $message->objects),
                'zones' => $this->merge($event->zones, $message->zones),
                'started_at' => Carbon::createFromTimestampUTC($message->startTime),
                'ended_at' => $message->endTime !== null ? Carbon::createFromTimestampUTC($message->endTime) : null,
            ])->save();

            $this->attachMedia($event, $message);

            $becameAlert = $event->type === 'alert' && ! $wasAlert;

            if ($becameAlert && $this->shouldAlert($event, $camera)) {
                SendEventAlert::dispatch($event->id)
                    ->onQueue(config('smarthome.queues.critical'))
                    ->afterCommit();
            }

            return $created ? IngestionOutcome::Created : IngestionOutcome::Updated;
        });
    }

    private function shouldAlert(Event $event, Camera $camera): bool
    {
        return $camera->site->mode->isArmed()
            && in_array($event->type, config('smarthome.alerts.severities'), true)
            && $event->review_status === EventReviewStatus::Detected;
    }

    /**
     * Références vers les fichiers Frigate de la première détection : capture dès
     * qu'elle existe, clip une fois l'événement terminé.
     */
    private function attachMedia(Event $event, ReviewMessage $message): void
    {
        $detection = $message->detections[0] ?? null;

        if ($detection === null) {
            return;
        }

        $retention = $event->started_at->copy()->addDays(config('smarthome.frigate.retention_days'));

        $this->reference($event, MediaKind::Snapshot, "events/{$detection}/snapshot.jpg", $retention);

        if ($message->isEnd()) {
            $this->reference($event, MediaKind::Clip, "events/{$detection}/clip.mp4", $retention);
        }
    }

    private function reference(Event $event, MediaKind $kind, string $uri, CarbonInterface $retention): void
    {
        $media = $event->media()->firstOrCreate(
            ['kind' => $kind],
            [
                'uri' => $uri,
                'status' => MediaStatus::Available,
                'retention_until' => $retention,
                'protected' => $event->evidence_protected,
            ],
        );

        // Nouveau fichier d'une intrusion déjà confirmée : il doit aussi être conservé par Frigate.
        if ($media->wasRecentlyCreated && $event->evidence_protected) {
            RetainEvidenceInFrigate::dispatch($event->id)
                ->onQueue(config('smarthome.queues.media'))
                ->afterCommit();
        }
    }

    /**
     * @param  list<string>|null  $current
     * @param  list<string>  $incoming
     * @return list<string>
     */
    private function merge(?array $current, array $incoming): array
    {
        return array_values(array_unique([...($current ?? []), ...$incoming]));
    }
}
