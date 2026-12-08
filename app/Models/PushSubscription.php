<?php

namespace App\Models;

use Minishlink\WebPush\ContentEncoding;
use NotificationChannels\WebPush\PushSubscription as BasePushSubscription;

/**
 * Abonnement Web Push d'un navigateur. Les clés du navigateur sont chiffrées au repos.
 */
class PushSubscription extends BasePushSubscription
{
    protected $fillable = ['endpoint', 'public_key', 'auth_token', 'content_encoding', 'user_agent'];

    protected $hidden = ['public_key', 'auth_token'];

    protected function casts(): array
    {
        return [
            'content_encoding' => ContentEncoding::class,
            'public_key' => 'encrypted',
            'auth_token' => 'encrypted',
        ];
    }
}
