#!/usr/bin/env bash
# INNOVPOINTAGE — mise à jour du serveur, à lancer par l'utilisateur innov :
#   sudo -u innov bash /var/www/innovpointage/scripts/serveur/deployer.sh
# Récupère la branche suivie, installe les dépendances, migre la base, reconstruit l'interface.
set -euo pipefail
APP_DIR="${APP_DIR:-/var/www/innovpointage}"
cd "$APP_DIR"

echo "-> Code"
git fetch --quiet origin
git reset --hard --quiet "origin/$(git rev-parse --abbrev-ref HEAD)"
echo "   version $(git log -1 --format='%h %s')"

echo "-> Serveur (Laravel)"
cd backend
php artisan down --retry=15 >/dev/null || true
composer install --no-dev --optimize-autoloader --no-interaction -q
php artisan migrate --force
php artisan config:cache >/dev/null
php artisan route:cache >/dev/null
php artisan view:cache >/dev/null
php artisan queue:restart >/dev/null
php artisan up >/dev/null

echo "-> Interface (React)"
cd ../frontend
npm ci --no-audit --no-fund --loglevel=error
npm run build --silent

echo "Mise à jour terminée."
