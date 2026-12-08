# Architecture (Sprints 1 à 4)

```
Navigateur (PWA, HTTPS + MFA)
   │ 443 (127.0.0.1:8080 en dev)
nginx ── php-fpm (Laravel 13 + Inertia/React) ── worker (files Redis)
                    │            │                    │
                  MySQL        Redis              Mosquitto ── Frigate (go2rtc) ── WireGuard ── caméra
                                                      └─────── Home Assistant ──── WireGuard ── appareils
```

Réseau Docker `backend` interne (sans Internet) ; seul nginx est aussi sur `edge`.

## Domaine

- `sites` (mode : maison, absence, nuit, confidentialité, maintenance), `rooms`, `site_user` (rôle).
- `cameras` (nom Frigate, jamais d'URL ni d'identifiant), `devices` (entité Home Assistant), `zones`, `rules`.
- `events` (idempotence par `source_event_id` Frigate), `media` (SHA-256, rétention, preuve protégée).
- `commands` (ULID public, `Idempotency-Key`, expiration, `pending → sent → executed | failed | expired`).
- `audit_logs` (ajout seul).

## Rôles

| Rôle               | Voir le site         | Images / événements | Modes et commandes | Administration |
| ------------------ | -------------------- | ------------------- | ------------------ | -------------- |
| Administrateur     | oui                  | oui                 | oui                | oui            |
| Opérateur familial | oui                  | oui                 | oui                | non            |
| Lecteur            | oui                  | oui                 | non                | non            |
| Maintenance        | oui (état technique) | **non**             | non                | non            |

## API v1 (session même origine + CSRF + second facteur)

| Méthode | Route                                                                        | Notes                                  |
| ------- | ---------------------------------------------------------------------------- | -------------------------------------- |
| GET     | `/api/v1/health`                                                             | Public, `{"status":"ok"}` uniquement   |
| GET     | `/api/v1/sites`, `/sites/{id}`, `/sites/{id}/cameras`, `/sites/{id}/devices` | Paginé                                 |
| PUT     | `/api/v1/sites/{id}/mode`                                                    | Audité                                 |
| GET     | `/api/v1/events`, `/events/{id}`                                             | Pagination par curseur, filtres        |
| POST    | `/api/v1/devices/{id}/commands`                                              | 202, en-tête `Idempotency-Key`, 20/min |
| GET     | `/api/v1/commands/{ulid}`                                                    | Suivi du statut                        |
| PATCH   | `/api/v1/events/{id}/review`                                                 | Admin/opérateur, transitions bornées   |
| GET     | `/api/v1/media/{id}`                                                         | Relais Frigate, audité, 300/min        |

## Chaîne des événements (Sprint 2)

```
Frigate --MQTT frigate/reviews (QoS 1)--> app:frigate-listen --file critical--> IngestFrigateReview
   --> ReviewIngestor (upsert idempotent par id de revue, verrou ligne)
       --> Event + références Media (capture, clip) ; jamais d'image stockée par Laravel
       --> si site armé (absence, nuit) et sévérité « alert » : SendEventAlert (file critical)
           --> une AlertDelivery par membre et par canal (database, mail), puis audit « alert.sent »
```

- **Validation stricte** : message borné à 64 Kio, JSON de profondeur 16, champs validés ;
  un message invalide est journalisé (noms de champs seulement) puis ignoré.
- **Vie privée** : sous-étiquettes Frigate (noms reconnus, plaques) jamais stockées ;
  en mode confidentialité, aucun événement n'est conservé ; aucune image dans les alertes.
- **Idempotence** : message rejoué = aucun doublon ; la sévérité ne fait que monter ;
  un message en retard après la fin est ignoré ; une alerte n'est jamais envoyée deux fois.
- **Médias** : le navigateur appelle `/api/v1/media/{id}` ; Laravel vérifie le rôle (pas le
  profil maintenance), relaie depuis l'API interne de Frigate (chemins en liste blanche,
  `Range` transmis pour les clips), en-têtes `no-store` et `nosniff`, audit `media.viewed`.
- **Revue** : détecté/notifié → en revue → confirmé / fausse alerte / ignoré → clos.
  Une intrusion confirmée protège ses médias ; la revue acquitte les alertes en attente.

## Sprint 3 : modes, direct, notifications

- **Modes vers Frigate** : tout changement de mode met en file `PropagateSiteMode` (file critical),
  qui publie `frigate/<caméra>/{detect,recordings,snapshots}/set` (ON/OFF ; tout OFF en
  confidentialité). L'état réel vient de `frigate/<caméra>/<fonction>/state`, reçu par
  `app:frigate-listen` : la caméra n'est « confirmée » que si chaque fonction correspond.
- **Direct** : `POST /api/v1/cameras/{id}/live` (rôle autorisé, site hors confidentialité, audit
  `live.started`) renvoie `/live/ws?src=<caméra>&token=<jeton 30 s>`. nginx fait un
  `auth_request` vers `/internal/live/authorize` (location `internal`) : forme exacte de l'URL,
  jeton HMAC, même utilisateur que la session, second facteur, mode rechargé. Seul ce chemin
  atteint le relais MSE interne de Frigate ; ni cookie ni API go2rtc ne sont exposés.
  Le navigateur coupe le flux après `LIVE_MAX_DURATION_SECONDS` (300 s par défaut).
- **Notifications téléphone** : Web Push (VAPID, charge chiffrée RFC 8291), service worker
  `public/sw.js` sans cache. Abonnements limités aux services push connus (anti-SSRF), clés du
  navigateur chiffrées au repos. Alerte = objet + caméra + lien interne, jamais d'image.

À vérifier au premier démarrage réel : chemin `/live/mse/api/ws` du relais Frigate 0.18 et
sujets d'état MQTT (`docs.frigate.video/integrations/mqtt`).

## Sprint 4 : preuves, domotique, supervision, sauvegardes

- **Conservation des preuves** : une intrusion confirmée (ou un média arrivé après la
  confirmation) met en file `RetainEvidenceInFrigate` (file media, 10 essais espacés), qui
  appelle `POST /api/events/<id>/retain` sur Frigate. Tant que Frigate n'a pas confirmé, la
  page de l'événement affiche « conservation en cours ». Audit `evidence.retained`.
- **Rétention** : `app:media:expire` (chaque jour à 03 h 30) marque « expirés » les médias non
  protégés au-delà de `retention_until` ; l'API renvoie alors 410 `media_expired`. Frigate
  supprime lui-même les fichiers selon sa configuration.
- **Home Assistant** : `SyncDeviceStates` (chaque minute) lit `GET /api/states` et met à jour
  l'état et la dernière vue de chaque équipement ; un équipement absent passe en `missing`.
- **Supervision** : `app:health:check` (chaque minute) vérifie base, cache, files (seuil de la
  file critical), écouteur MQTT (battement de cœur de 30 s), Frigate, application des modes aux
  caméras, Home Assistant, disque et dernière sauvegarde. Une brique doit échouer deux fois de
  suite avant d'alerter les administrateurs (base + Web Push) ; son rétablissement est signalé
  une fois. Un envoi en échec est retenté à la vérification suivante, et une sonde qui dépend
  d'un service en panne passe en « inconnu » sans interrompre les autres. L'application des
  modes aux caméras est calculée site par site : page et alertes limitées aux administrateurs
  du site concerné. Page `/health` réservée aux administrateurs. Audit `health.changed`.
- **Sauvegardes** : conteneur `backup` (profil `backup`, restic 0.18) : dump MySQL en flux,
  configurations Frigate et Home Assistant, clips Frigate ; rétention 7 jours / 4 semaines /
  6 mois, vérification d'un échantillon de 2 % des données à chaque passage. Le résultat est
  écrit dans un fichier d'état lu en lecture seule par Laravel. Procédure : `docs/restauration.md`.
  Le dépôt restic est un volume local : une copie hors site est à décider (dépense).

## Prochains sprints

- **Sprint 5** : règles et scénarios (dissuasion avec confirmation), Reverb (temps réel), Horizon.
