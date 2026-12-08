<?php

return [

    /*
    | Fuseau d'affichage. Les horodatages sont stockés en UTC.
    */
    'display_timezone' => env('DISPLAY_TIMEZONE', 'Africa/Abidjan'),

    /*
    | Exiger un second facteur (TOTP confirmé ou passkey) pour tout accès
    | authentifié. Ne jamais désactiver en production.
    */
    'require_second_factor' => (bool) env('REQUIRE_SECOND_FACTOR', true),

    /*
    | Files Redis séparées (dossier technique, chapitre 18).
    */
    'queues' => [
        'critical' => env('QUEUE_CRITICAL', 'critical'),     // alertes et commandes
        'normal' => env('QUEUE_NORMAL', 'normal'),           // événements
        'media' => env('QUEUE_MEDIA', 'media'),              // exports et copies
        'enrichment' => env('QUEUE_ENRICHMENT', 'enrichment'), // IA et rapports
    ],

    'commands' => [
        // Une commande non envoyée dans ce délai expire et n'est jamais rejouée.
        'ttl_seconds' => (int) env('COMMAND_TTL_SECONDS', 30),
        // Durée maximale d'une sirène, arrêt automatique ensuite.
        'siren_max_seconds' => (int) env('SIREN_MAX_SECONDS', 120),
    ],

    /*
    | Passerelle domotique. « fake » simule Home Assistant (développement, tests).
    */
    'device_gateway' => env('DEVICE_GATEWAY', 'fake'),

    'home_assistant' => [
        'url' => env('HOME_ASSISTANT_URL', 'http://homeassistant:8123'),
        // Jeton longue durée dédié à Laravel : jamais exposé au navigateur ni journalisé.
        'token' => env('HOME_ASSISTANT_TOKEN'),
        'timeout' => (int) env('HOME_ASSISTANT_TIMEOUT', 5),
    ],

];
