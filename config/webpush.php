<?php

use App\Models\PushSubscription;

return [

    /*
    | Clés VAPID (php artisan webpush:vapid --show). La clé privée est un secret :
    | en conteneur, elle vient de VAPID_PRIVATE_KEY_FILE (secret Docker).
    */
    'vapid' => [
        'subject' => env('VAPID_SUBJECT', 'mailto:securite@example.invalid'),
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'pem_file' => null,
    ],

    'model' => PushSubscription::class,

    'table_name' => 'push_subscriptions',

    'database_connection' => null,

    'client_options' => ['timeout' => 10, 'allow_redirects' => false],

    'automatic_padding' => true,

    /*
    | Services push autorisés (suffixes d'hôte, HTTPS uniquement). Empêche qu'un
    | abonnement fasse appeler par le serveur une adresse interne (SSRF).
    */
    'allowed_hosts' => [
        'fcm.googleapis.com',
        'updates.push.services.mozilla.com',
        'push.services.mozilla.com',
        'web.push.apple.com',
        'notify.windows.com',
    ],

];
