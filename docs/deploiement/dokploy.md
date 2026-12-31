# Déployer INNOVPOINTAGE avec Dokploy

Testé le 31/12/2026 : image construite, pile complète démarrée (web, file de tâches,
planificateur, PostgreSQL 16, Redis 7), migrations jouées, superadmin créé et connecté.

## 1. DNS (chez le gestionnaire de lenuxwood.com)

Enregistrement **A** : `pointage` → adresse IP du VPS Hostinger. Attendre qu'il réponde
(`ping pointage.lenuxwood.com`) avant d'activer HTTPS.

## 2. Resend

Dans Resend › Domains, le domaine `lenuxwood.com` doit être **Verified** (enregistrements
SPF/DKIM ajoutés au DNS). Sinon l'envoi depuis `no-reply@lenuxwood.com` est refusé.

## 3. Projet Dokploy

1. **Create Project** › `innovpointage` › **Create Service** › **Compose** (type Docker Compose).
2. Onglet **General** › Provider **GitHub**, dépôt `Application-de-GRH`, branche `main`,
   Compose Path : `./docker-compose.dokploy.yml`.
3. Onglet **Environment** : coller le bloc de la section 4, remplir les valeurs, **Save**.
4. Onglet **Domains** › **Add Domain** : Host `pointage.lenuxwood.com`, Path `/`,
   Service `innov-web`, Container Port `80`, HTTPS activé, Certificate **Let's Encrypt**.
5. **Deploy**. La première construction prend 5 à 10 minutes.

## 4. Variables d'environnement (onglet Environment)

```env
APP_NAME=INNOVPOINTAGE
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:A_GENERER
APP_URL=https://pointage.lenuxwood.com
APP_TIMEZONE=UTC
APP_LOCALE=fr
APP_FALLBACK_LOCALE=fr
ORGANIZATION_DEFAULT_TIMEZONE=Africa/Douala
INNOV_SELF_REGISTRATION=false
INNOV_BADGE_SECRET=A_GENERER

LOG_CHANNEL=stderr
LOG_LEVEL=warning

DB_CONNECTION=pgsql
DB_PORT=5432
DB_DATABASE=innovpointage
DB_USERNAME=innovpointage
DB_PASSWORD=A_GENERER

SESSION_DRIVER=redis
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_DOMAIN=pointage.lenuxwood.com
SESSION_SECURE_COOKIE=true
SANCTUM_STATEFUL_DOMAINS=pointage.lenuxwood.com

QUEUE_CONNECTION=redis
CACHE_STORE=redis
REDIS_CLIENT=predis
REDIS_PORT=6379
REDIS_PASSWORD=null
BROADCAST_CONNECTION=log
FILESYSTEM_DISK=local

MAIL_MAILER=resend
RESEND_API_KEY=re_VOTRE_CLE
MAIL_FROM_ADDRESS=no-reply@lenuxwood.com
MAIL_FROM_NAME=INNOVPOINTAGE
```

`DB_HOST` et `REDIS_HOST` sont fixés par le compose (`innov-db`, `innov-redis`) : ne pas
les mettre ici.

Générer les trois secrets sur le VPS (ou tout terminal Linux/WSL) :

```bash
echo "APP_KEY=base64:$(openssl rand -base64 32)"
echo "INNOV_BADGE_SECRET=$(openssl rand -hex 32)"
echo "DB_PASSWORD=$(openssl rand -hex 24)"
```

- **INNOV_BADGE_SECRET ne doit jamais changer** : il signe les QR des badges. S'il change,
  tous les badges imprimés deviennent invalides.
- **DB_PASSWORD** est lu au premier démarrage de PostgreSQL. Le changer ensuite ne change
  pas le mot de passe de la base.
- La clé Resend ne se colle que dans Dokploy, jamais dans un message ni dans le dépôt.

## 5. Créer le superadministrateur

Dokploy › service Compose › onglet **Docker** (ou **Logs** › terminal) › conteneur
`innov-web` › **Terminal**, puis :

```bash
su -s /bin/bash www-data -c "php artisan innov:operator:create votre@email 'Votre Nom'"
```

La commande affiche un mot de passe provisoire. Connexion sur
`https://pointage.lenuxwood.com/innovtech/connexion`, puis changer le mot de passe dans
**Mon compte**.

Depuis le VPS en SSH, équivalent :

```bash
docker exec -it -u www-data $(docker ps -qf name=innov-web) php artisan innov:operator:create votre@email 'Votre Nom'
```

## 6. Tester l'envoi d'e-mails

```bash
su -s /bin/bash www-data -c "php artisan innov:mail:test votre@email"
```

## 7. Mises à jour et sauvegardes

- Chaque mise à jour : **Deploy** dans Dokploy (ou activer Auto Deploy sur `main`).
  Les migrations sont jouées automatiquement au démarrage de `innov-web`.
- Volumes nommés : `innov-db` (base), `innov-storage` (photos, PDF), `innov-redis`.
  Programmer une sauvegarde de `innov-db` et `innov-storage` dans Dokploy › Volume Backups.
