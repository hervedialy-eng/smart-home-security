<?php

namespace App\Jobs;

use App\Enums\AlertDeliveryState;
use App\Enums\EventReviewStatus;
use App\Models\AlertDelivery;
use App\Models\Event;
use App\Models\User;
use App\Notifications\IntrusionAlert;
use App\Services\AuditLogger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use Throwable;

/**
 * Prévient les membres du site autorisés à voir les images. Chaque envoi est
 * tracé par membre et par canal ; un nouvel essai ne renvoie jamais une alerte
 * déjà remise.
 */
class SendEventAlert implements ShouldQueue
{
    use Queueable;

    /** Nom de canal configurable -> classe de canal Laravel. */
    private const array CHANNELS = ['webpush' => WebPushChannel::class];

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 30];

    public function __construct(public readonly int $eventId) {}

    public function handle(AuditLogger $audit): void
    {
        $event = Event::query()->with(['site', 'camera'])->find($this->eventId);

        // L'incident a pu être traité, ou le site désarmé, entre-temps.
        if ($event === null || $event->review_status->isReviewed() || ! $event->site->mode->isArmed()) {
            return;
        }

        $recipients = $event->site->members()->get()
            ->filter(fn (User $user): bool => (bool) $user->roleOn($event->site)?->canViewMedia());

        $channels = config('smarthome.alerts.channels');
        $delivered = 0;
        $failed = 0;

        foreach ($recipients as $user) {
            foreach ($channels as $channel) {
                // Pas d'appareil abonné : aucun envoi push à tracer pour ce membre.
                if ($channel === 'webpush' && $user->pushSubscriptions()->doesntExist()) {
                    continue;
                }

                $delivery = AlertDelivery::query()->firstOrCreate([
                    'event_id' => $event->id,
                    'user_id' => $user->id,
                    'channel' => $channel,
                ]);

                if ($delivery->state !== AlertDeliveryState::Pending && $delivery->state !== AlertDeliveryState::Failed) {
                    continue;
                }

                try {
                    Notification::sendNow($user, new IntrusionAlert($event), [self::CHANNELS[$channel] ?? $channel]);
                    $delivery->update(['state' => AlertDeliveryState::Delivered, 'delivered_at' => now(), 'error' => null]);
                    $delivered++;
                } catch (Throwable $e) {
                    // On garde le type d'erreur, jamais son message (il peut contenir un secret SMTP).
                    $delivery->update(['state' => AlertDeliveryState::Failed, 'error' => class_basename($e)]);
                    Log::error('Alerte non remise.', ['event_id' => $event->id, 'channel' => $channel, 'error' => class_basename($e)]);
                    $failed++;
                }
            }
        }

        if ($delivered > 0) {
            // Mise à jour conditionnelle : une revue humaine faite pendant l'envoi n'est jamais écrasée.
            Event::query()
                ->whereKey($event->id)
                ->where('review_status', EventReviewStatus::Detected)
                ->update(['review_status' => EventReviewStatus::Notified]);
        }

        $audit->record('alert.sent', $event, [
            'delivered' => $delivered,
            'failed' => $failed,
            'channels' => $channels,
        ], $event->site);

        if ($failed > 0) {
            // Nouvel essai uniquement pour les envois en échec.
            $this->release($this->backoff[$this->attempts() - 1] ?? 60);
        }
    }
}
