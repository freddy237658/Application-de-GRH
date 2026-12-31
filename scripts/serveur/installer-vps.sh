#!/usr/bin/env bash
# INNOVPOINTAGE — première installation sur un VPS Ubuntu 24.04 vierge, à lancer en root :
#   sudo DOMAINE=pointage.lenuxwood.com EMAIL_ADMIN=vous@lenuxwood.com DEPOT=git@github.com:freddy237658/Application-de-GRH.git bash installer-vps.sh
# Idempotent : peut être relancé sans casser une installation existante.
set -euo pipefail

: "${DOMAINE:?Indiquez DOMAINE, par ex. pointage.lenuxwood.com}"
: "${EMAIL_ADMIN:?Indiquez EMAIL_ADMIN, adresse pour les avis du certificat HTTPS}"
: "${DEPOT:?Indiquez DEPOT, adresse git du depot}"
BRANCHE="${BRANCHE:-main}"
APP_DIR=/var/www/innovpointage
APP_USER=innov
[ "$(id -u)" -eq 0 ] || { echo "À lancer en root (sudo)."; exit 1; }
. /etc/os-release
[ "${VERSION_ID:-}" = "24.04" ] || echo "Attention : testé pour Ubuntu 24.04 (détecté : ${PRETTY_NAME:-inconnu})."

echo "== 1/9 Paquets système"
export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get install -y -q ca-certificates curl gnupg git unzip ufw nginx supervisor redis-server \
  postgresql postgresql-contrib certbot python3-certbot-nginx \
  php8.3-fpm php8.3-cli php8.3-pgsql php8.3-redis php8.3-intl php8.3-gd php8.3-zip \
  php8.3-mbstring php8.3-xml php8.3-bcmath php8.3-curl composer
if ! command -v node >/dev/null || [ "$(node -p 'process.versions.node.split(".")[0]')" -lt 24 ]; then
  curl -fsSL https://deb.nodesource.com/setup_24.x | bash -
  apt-get install -y -q nodejs
fi

echo "== 2/9 Pare-feu (SSH, HTTP, HTTPS)"
ufw allow OpenSSH >/dev/null
ufw allow 'Nginx Full' >/dev/null
ufw --force enable >/dev/null

echo "== 3/9 Utilisateur ${APP_USER}"
id "$APP_USER" >/dev/null 2>&1 || adduser --system --group --home "/home/${APP_USER}" --shell /bin/bash "$APP_USER"
mkdir -p "/home/${APP_USER}/.ssh" && chown -R "$APP_USER:$APP_USER" "/home/${APP_USER}/.ssh" && chmod 700 "/home/${APP_USER}/.ssh"
if [ ! -f "/home/${APP_USER}/.ssh/id_ed25519" ]; then
  sudo -u "$APP_USER" ssh-keygen -t ed25519 -N '' -C "innovpointage@${DOMAINE}" -f "/home/${APP_USER}/.ssh/id_ed25519" >/dev/null
fi
sudo -u "$APP_USER" sh -c 'ssh-keyscan -H github.com >> ~/.ssh/known_hosts 2>/dev/null; sort -u -o ~/.ssh/known_hosts ~/.ssh/known_hosts'

echo "== 4/9 Base de données PostgreSQL"
DB_PASS_FILE=/root/innovpointage-db-password
[ -f "$DB_PASS_FILE" ] || { openssl rand -hex 24 > "$DB_PASS_FILE"; chmod 600 "$DB_PASS_FILE"; }
DB_PASS="$(cat "$DB_PASS_FILE")"
sudo -u postgres psql -tAc "SELECT 1 FROM pg_roles WHERE rolname='innovpointage'" | grep -q 1 \
  || sudo -u postgres psql -c "CREATE ROLE innovpointage LOGIN PASSWORD '${DB_PASS}'"
sudo -u postgres psql -tAc "SELECT 1 FROM pg_database WHERE datname='innovpointage'" | grep -q 1 \
  || sudo -u postgres createdb -O innovpointage innovpointage

echo "== 5/9 Code de l'application"
mkdir -p "$APP_DIR" && chown "$APP_USER:$APP_USER" "$APP_DIR"
if [ ! -d "$APP_DIR/.git" ]; then
  if ! sudo -u "$APP_USER" git clone --branch "$BRANCHE" "$DEPOT" "$APP_DIR"; then
    echo
    echo "Clonage impossible. Ajoutez cette clé dans GitHub > dépôt > Settings > Deploy keys (lecture seule), puis relancez :"
    cat "/home/${APP_USER}/.ssh/id_ed25519.pub"
    exit 1
  fi
fi

echo "== 6/9 Fichier .env"
ENV="$APP_DIR/backend/.env"
if [ ! -f "$ENV" ]; then
  sed -e "s#pointage.lenuxwood.com#${DOMAINE}#g" -e "s#^DB_PASSWORD=.*#DB_PASSWORD=${DB_PASS}#" \
      -e "s#^INNOV_BADGE_SECRET=.*#INNOV_BADGE_SECRET=$(openssl rand -hex 32)#" \
      "$APP_DIR/backend/.env.production.example" > "$ENV"
  chown "$APP_USER:$APP_USER" "$ENV" && chmod 600 "$ENV"
  sudo -u "$APP_USER" sh -c "cd $APP_DIR/backend && composer install --no-dev --optimize-autoloader --no-interaction -q && php artisan key:generate --force"
fi

echo "== 7/9 PHP-FPM, Nginx, file de tâches, tâches planifiées"
cp "$APP_DIR/infrastructure/php/innovpointage-fpm.conf" /etc/php/8.3/fpm/pool.d/innovpointage.conf
systemctl restart php8.3-fpm
sed "s#DOMAINE#${DOMAINE}#g" "$APP_DIR/infrastructure/nginx/innovpointage.conf" > /etc/nginx/sites-available/innovpointage
ln -sf /etc/nginx/sites-available/innovpointage /etc/nginx/sites-enabled/innovpointage
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx
cp "$APP_DIR/infrastructure/supervisor/innovpointage-queue.conf" /etc/supervisor/conf.d/innovpointage-queue.conf
echo "* * * * * ${APP_USER} cd ${APP_DIR}/backend && php artisan schedule:run >> /dev/null 2>&1" > /etc/cron.d/innovpointage
chmod 644 /etc/cron.d/innovpointage

echo "== 8/9 Première mise en ligne"
sudo -u "$APP_USER" bash "$APP_DIR/scripts/serveur/deployer.sh"
supervisorctl reread >/dev/null && supervisorctl update >/dev/null

echo "== 9/9 Certificat HTTPS"
if certbot --nginx -d "$DOMAINE" --non-interactive --agree-tos -m "$EMAIL_ADMIN" --redirect; then
  echo "HTTPS actif."
else
  echo "Certificat non obtenu : vérifiez que ${DOMAINE} pointe bien vers ce serveur (enregistrement DNS A), puis :"
  echo "  certbot --nginx -d ${DOMAINE} -m ${EMAIL_ADMIN} --agree-tos --redirect"
fi

echo
echo "Terminé : https://${DOMAINE}"
echo "Reste à faire : clé Resend dans ${ENV} (RESEND_API_KEY), puis le superadministrateur :"
echo "  sudo -u ${APP_USER} php ${APP_DIR}/backend/artisan innov:operator:create vous@lenuxwood.com \"Votre nom\""
