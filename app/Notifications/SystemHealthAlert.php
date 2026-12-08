<?php

namespace App\Notifications;

use App\Services\Health\ComponentHealth;
use App\Services\Health\HealthStatus;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Panne ou rétablissement d'une brique de la plateforme, pour les administrateurs.
 */
class SystemHealthAlert extends Notification
{
    public function __construct(public readonly ComponentHealth $component) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if (in_array('webpush', config('smarthome.alerts.channels'), true)
            && method_exists($notifiable, 'pushSubscriptions')
            && $notifiable->pushSubscriptions()->exists()) {
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }

    public function title(): string
    {
        return $this->component->status === HealthStatus::Ok
            ? "Rétabli : {$this->component->name}"
            : "{$this->component->status->label()} : {$this->component->name}";
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'health',
            'component' => $this->component->key,
            'status' => $this->component->status->value,
            'title' => $this->title(),
            'detail' => $this->component->detail,
        ];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title('Supervision')
            ->body($this->title())
            ->tag('health-'.$this->component->key)
            ->options(['TTL' => 3600, 'urgency' => $this->component->status === HealthStatus::Down ? 'high' : 'normal'])
            ->data(['url' => '/health']);
    }
}
