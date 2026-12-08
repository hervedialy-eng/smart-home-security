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

## Prochains sprints

- **Sprint 2** : consommateur MQTT Frigate (événements, médias), direct authentifié
  (nginx `auth_request` + jeton court vers go2rtc), propagation des modes à Frigate.
- **Sprint 3** : règles, notifications (Web Push, e-mail, Telegram), Reverb, Horizon.
- **Sprint 4** : santé système, sauvegarde/restauration restic, mode dégradé.
