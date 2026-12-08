# Smart Home Security

Plateforme Cloud de vidéosurveillance et de domotique résidentielle : direct authentifié,
détection (Frigate), enregistrements événementiels, modes, commandes de dissuasion et audit.

> État : **Sprint 1 (socle)**. Développement avec flux et appareils fictifs uniquement.
> Aucune donnée réelle avant validation réseau, sécurité et conformité (ARTCI).

## Démarrage rapide (sans Docker)

```bash
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate
npm install && npm run build
php artisan app:create-admin vous@example.com --name="Votre nom" --site="Domicile"
php artisan serve
```

À la première connexion, l'application impose l'activation de la double authentification
(application TOTP) ou d'une passkey.

## Environnement complet (Docker, flux fictif)

```bash
scripts/dev-secrets.sh                       # secrets locaux dans infra/secrets/ (non versionnés)
docker compose -f infra/compose.yaml up -d   # nginx, app, worker, MySQL, Redis, Mosquitto
docker compose -f infra/compose.yaml --profile video --profile domotique up -d   # + Frigate, Home Assistant
```

L'application est servie sur http://127.0.0.1:8080. Aucun autre port n'est publié.

## Tests et qualité

```bash
composer test                     # Pint, Larastan, PHPUnit
npm run check && npm run types:check
```

## Documentation

- [AGENTS.md](AGENTS.md) : règles de sécurité et de contribution
- [docs/architecture.md](docs/architecture.md) : architecture, rôles, API
- [docs/versions.md](docs/versions.md) : inventaire des versions épinglées
