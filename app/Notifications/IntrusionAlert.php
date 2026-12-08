<?php

namespace App\Notifications;

use App\Models\Event;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Alerte d'intrusion. Ne contient jamais d'image ni de lien direct vers un média :
 * le destinataire doit se connecter (avec second facteur) pour voir les preuves.
 */
class IntrusionAlert extends Notification
{
    private const array LABELS = [
        'person' => 'Personne',
        'car' => 'Véhicule',
        'motorcycle' => 'Moto',
        'bicycle' => 'Vélo',
        'dog' => 'Chien',
        'cat' => 'Chat',
    ];

    public function __construct(public readonly Event $event) {}

    /**
     * Les canaux sont imposés par SendEventAlert, un envoi par canal.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public static function labelFor(?string $label): string
    {
        return self::LABELS[$label] ?? ($label !== null ? ucfirst($label) : 'Mouvement');
    }

    public function title(): string
    {
        return self::labelFor($this->event->label).' détecté(e) : '.$this->event->camera->name;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'event_id' => $this->event->id,
            'site_id' => $this->event->site_id,
            'title' => $this->title(),
            'started_at' => $this->event->started_at->toIso8601String(),
        ];
    }

    /**
     * Charge utile chiffrée de bout en bout (RFC 8291). Aucune image, aucun nom de
     * personne : seulement l'objet détecté, la caméra et le lien vers l'événement.
     */
    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title('Alerte : '.$this->event->site->name)
            ->body($this->title())
            ->tag('event-'.$this->event->id)
            ->requireInteraction()
            ->options(['TTL' => 3600, 'urgency' => 'high'])
            ->data(['url' => route('events.show', $this->event, false)]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $time = $this->event->started_at->copy()->setTimezone(config('smarthome.display_timezone'));

        return (new MailMessage)
            ->subject('Alerte : '.$this->title())
            ->line('Site : '.$this->event->site->name)
            ->line('Heure : '.$time->format('d/m/Y H:i:s'))
            ->action('Voir l\'événement', route('events.show', $this->event))
            ->line('Les images ne sont accessibles qu\'après connexion avec second facteur.');
    }
}
