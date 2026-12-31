#!/usr/bin/env bash
# Rôles du conteneur : web (Nginx + PHP-FPM, migre la base au démarrage), queue (file de tâches), scheduler (tâches planifiées).
set -euo pipefail
cd /var/www/backend
role="${1:-web}"

missing=()
for v in APP_KEY INNOV_BADGE_SECRET DB_HOST DB_PASSWORD; do [ -n "${!v:-}" ] || missing+=("$v"); done
if [ ${#missing[@]} -gt 0 ]; then
  echo "Variables manquantes : ${missing[*]} (à renseigner dans l'onglet Environment de Dokploy)." >&2
  exit 1
fi

# Volume des fichiers (photos, journaux) : dossiers et droits à chaque démarrage.
mkdir -p storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views storage/logs
chown -R www-data:www-data storage bootstrap/cache

echo "Attente de PostgreSQL (${DB_HOST}:${DB_PORT:-5432})…"
for _ in $(seq 1 60); do
  pg_isready -q -h "$DB_HOST" -p "${DB_PORT:-5432}" && break
  sleep 2
done

as_www() { su -s /bin/bash www-data -c "$*"; }
as_www "php artisan config:cache && php artisan route:cache && php artisan view:cache" >/dev/null

case "$role" in
  web)
    as_www "php artisan migrate --force"
    # Superadministrateur à partir de ADMIN_* (créé une seule fois, jamais écrasé). Un échec ne bloque pas le site.
    as_www "php artisan innov:operator:ensure" || echo "Superadministrateur non créé : voir le message ci-dessus." >&2
    exec supervisord -c /etc/supervisord.conf
    ;;
  queue)
    exec su -s /bin/bash www-data -c "php artisan queue:work redis --sleep=3 --tries=3 --max-time=3600"
    ;;
  scheduler)
    exec su -s /bin/bash www-data -c "php artisan schedule:work"
    ;;
  *)
    exec "$@"
    ;;
esac
