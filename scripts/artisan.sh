#!/usr/bin/env bash
# Lance « php artisan … » dans le conteneur app de l'environnement Docker.
# Passe par app-entrypoint : `docker compose exec` ne l'exécute pas, et sans lui les secrets
# (*_FILE → DB_PASSWORD, REDIS_PASSWORD…) ne sont pas chargés (erreur « Access denied »).
# Exemple : scripts/artisan.sh app:create-admin vous@example.com --name="Votre nom" --site="Domicile"
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
tty=()
[ -t 0 ] || tty=(-T)
exec docker compose -f "$root/infra/compose.yaml" exec ${tty[@]+"${tty[@]}"} app app-entrypoint php artisan "$@"
