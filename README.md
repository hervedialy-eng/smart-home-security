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

Premier lancement (dépendances et base, une seule fois) :

```bash
cp .env.example .env
docker run --rm -v "$PWD:/var/www/html" smarthome-app:dev composer install   # réseau Internet requis
docker run --rm -v "$PWD:/var/www/html" smarthome-app:dev php artisan key:generate
npm ci && npm run build
scripts/artisan.sh migrate --force
scripts/artisan.sh app:create-admin vous@example.com --name="Votre nom" --site="Domicile"
scripts/artisan.sh app:add-camera Domicile salon --name="Salon"   # caméra du flux fictif
```

Parcours de test complet : [docs/test-local.md](docs/test-local.md).
Ajouter la webcam du Mac ou un téléphone : [docs/cameras.md](docs/cameras.md).

`scripts/artisan.sh` lance `php artisan` dans le conteneur en chargeant les secrets : un
`docker compose exec app php artisan …` direct échoue (« Access denied ») car il saute
l'entrypoint qui lit `infra/secrets/`.

## Tests et qualité

```bash
composer test                     # Pint, Larastan, PHPUnit
npm run check && npm run types:check
```

## Documentation

- [AGENTS.md](AGENTS.md) : règles de sécurité et de contribution
- [docs/architecture.md](docs/architecture.md) : architecture, rôles, API
- [docs/versions.md](docs/versions.md) : inventaire des versions épinglées
- [docs/test-local.md](docs/test-local.md) : tester la plateforme en local, pas à pas
