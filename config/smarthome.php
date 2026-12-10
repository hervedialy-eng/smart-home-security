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

    /*
    | Frigate (NVR). L'API (port 5000, sans authentification) n'est joignable que
    | sur le réseau interne : Laravel relaie les médias après contrôle d'accès.
    */
    'frigate' => [
        'url' => env('FRIGATE_URL', 'http://frigate:5000'),
        'timeout' => (int) env('FRIGATE_TIMEOUT', 10),
        'retention_days' => (int) env('FRIGATE_RETENTION_DAYS', 30),
        // Partie fixe de la configuration générée par la page Caméras (versionnée, sans secret).
        'base_config_path' => env('FRIGATE_BASE_CONFIG_PATH', base_path('infra/frigate/base.yml')),
        // Fichier écrit directement quand Frigate est arrêté (vide : jamais d'écriture directe).
        'config_path' => env('FRIGATE_CONFIG_PATH', ''),
        // Chemin RTSP publié par scripts/webcam-mac.sh sur le Mac (rtsp://127.0.0.1:8554/<chemin>).
        'mac_webcam_path' => env('FRIGATE_MAC_WEBCAM_PATH', 'webcam-mac'),
        // Délai avant de renvoyer le mode des sites après un redémarrage de Frigate.
        'restart_grace_seconds' => (int) env('FRIGATE_RESTART_GRACE_SECONDS', 60),
    ],

    /*
    | Direct (go2rtc via nginx). Le navigateur coupe le flux après cette durée.
    */
    'live' => [
        'max_duration_seconds' => (int) env('LIVE_MAX_DURATION_SECONDS', 300),
    ],

    /*
    | Courtier MQTT (Mosquitto). Compte « laravel » en lecture sur frigate/#.
    */
    'mqtt' => [
        'host' => env('MQTT_HOST', 'mosquitto'),
        'port' => (int) env('MQTT_PORT', 1883),
        'username' => env('MQTT_USERNAME', 'laravel'),
        // Secret : jamais journalisé ni exposé.
        'password' => env('MQTT_PASSWORD'),
        'client_id' => env('MQTT_CLIENT_ID', 'smarthome-laravel'),
        // « fake » en tests et sans courtier ; « broker » en conteneur.
        'publisher' => env('MQTT_PUBLISHER', 'fake'),
        'topic_prefix' => env('FRIGATE_TOPIC_PREFIX', 'frigate'),
        // Au-delà, le message est rejeté sans être décodé.
        'max_payload_bytes' => (int) env('MQTT_MAX_PAYLOAD_BYTES', 65536),
    ],

    /*
    | Alertes. « database » alimente l'interface ; « webpush » prévient les
    | téléphones abonnés (clés VAPID requises) ; « mail » nécessite un serveur SMTP.
    | Aucune image n'est jamais jointe à une alerte.
    */
    'alerts' => [
        'channels' => array_values(array_filter(explode(',', (string) env('ALERT_CHANNELS', 'database,webpush')))),
        // Sévérités Frigate qui déclenchent une alerte quand le site est armé.
        'severities' => ['alert'],
    ],

    /*
    | Supervision. Une brique doit être en défaut sur deux vérifications de suite
    | avant d'alerter les administrateurs (pas d'alerte sur un simple à-coup).
    */
    'health' => [
        'critical_queue_threshold' => (int) env('HEALTH_CRITICAL_QUEUE_THRESHOLD', 50),
        'failures_before_alert' => (int) env('HEALTH_FAILURES_BEFORE_ALERT', 2),
        // Pourcentage d'espace libre sous lequel le disque est dégradé, puis en panne.
        'disk_warning_percent' => (int) env('HEALTH_DISK_WARNING_PERCENT', 15),
        'disk_critical_percent' => (int) env('HEALTH_DISK_CRITICAL_PERCENT', 5),
    ],

    /*
    | Sauvegardes (conteneur restic, profil « backup »). Laravel lit seulement le
    | fichier d'état déposé par le conteneur ; il n'a aucun accès au dépôt restic.
    */
    'backup' => [
        'status_file' => env('BACKUP_STATUS_PATH', storage_path('app/backup-status/status.json')),
        'max_age_hours' => (int) env('BACKUP_MAX_AGE_HOURS', 26),
    ],

];
