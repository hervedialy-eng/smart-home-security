# Architecture (Sprint 1)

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

## Prochains sprints

- **Sprint 3** : direct authentifié (nginx `auth_request` + jeton court vers go2rtc),
  propagation des modes à Frigate, notifications Web Push et Telegram, Reverb, Horizon.
- **Sprint 4** : santé système, sauvegarde/restauration restic, purge selon rétention, mode dégradé.
