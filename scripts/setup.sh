#!/usr/bin/env bash
# Premier démarrage de l'environnement local INNOVPOINTAGE (à lancer depuis la racine du dépôt).
set -euo pipefail
cd "$(dirname "$0")/.."

echo "1/5 Fichier d'environnement"
[ -f backend/.env ] || cp backend/.env.example backend/.env

echo "2/5 Construction des images et démarrage de PostgreSQL et Redis"
export UID GID="$(id -g)"
docker compose build --build-arg UID="$(id -u)" --build-arg GID="$(id -g)" app queue
docker compose up -d postgres redis mailpit

echo "3/5 Dépendances PHP et clé de l'application"
docker compose run --rm app composer install
grep -q '^APP_KEY=base64' backend/.env || docker compose run --rm app php artisan key:generate

echo "4/5 Création des tables"
docker compose run --rm app php artisan migrate --force

echo "5/5 Démarrage de tous les services"
docker compose up -d

echo
echo "Terminé. Ouvrez http://localhost:5173 (le premier chargement du frontend peut prendre 1 à 2 minutes)."
