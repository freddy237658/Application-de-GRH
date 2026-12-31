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

Toute la configuration fixe (base, Redis, sessions, langue, fuseau…) est déjà écrite dans
`docker-compose.dokploy.yml`. Dans Dokploy, il ne reste que ce qui est propre à votre serveur :

```env
DOMAIN=pointage.lenuxwood.com
APP_KEY=base64:A_GENERER
INNOV_BADGE_SECRET=A_GENERER
DB_PASSWORD=A_GENERER
RESEND_API_KEY=re_VOTRE_CLE

ADMIN_EMAIL=votre@email
ADMIN_PASSWORD=UN_MOT_DE_PASSE_SOLIDE
ADMIN_FIRST_NAME=Prénom
ADMIN_NAME=Nom
```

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
- Les secrets et la clé Resend ne se collent que dans Dokploy, jamais dans un message ni dans le dépôt.
- Pour changer une valeur fixe (ex. `MAIL_FROM_ADDRESS`, par défaut `no-reply@lenuxwood.com`),
  ajoutez la variable du même nom dans Dokploy.

## 5. Superadministrateur

Il est créé automatiquement au premier démarrage à partir de `ADMIN_EMAIL`, `ADMIN_PASSWORD`,
`ADMIN_FIRST_NAME` et `ADMIN_NAME` (mot de passe : 10 caractères minimum, lettres et chiffres).
Les journaux de `innov-web` affichent « Superadministrateur créé ».

- Connexion : `https://pointage.lenuxwood.com/innovtech/connexion`.
- Aux déploiements suivants, le compte existe déjà : il n'est jamais modifié, un mot de passe
  changé dans **Mon compte** reste valable. Vous pouvez donc retirer `ADMIN_PASSWORD` de Dokploy
  après le premier démarrage.
- Autre superadministrateur, plus tard, depuis le terminal du conteneur `innov-web` :

```bash
su -s /bin/bash www-data -c "php artisan innov:operator:create autre@email 'Nom'"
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

## 8. Site vitrine

Le site est le service `innov-site` du même `docker-compose.dokploy.yml` : il est construit avec
l'application au prochain **Deploy**. Il reste invisible tant qu'aucun domaine ne pointe vers lui.

1. **DNS** : enregistrement **A** de l'adresse choisie (ex. `innovpointage`) → adresse IP du VPS.
2. **Environment** : ajouter `SITE_DOMAIN=innovpointage.lenuxwood.com` (l'adresse choisie, sans `https://`).
   Facultatif : `INNOV_CONTACT_EMAIL=contact@exemple.cm` pour recevoir les demandes de démonstration
   ailleurs que chez les superadministrateurs.
3. **Domains** › **Add Domain** : Host = la même adresse, Path `/`, Service `innov-site`,
   Container Port `80`, HTTPS activé, Certificate **Let's Encrypt**.
4. **Deploy**, puis envoyer une demande de démonstration depuis le site pour vérifier l'e-mail.

Coordonnées et présentation d'INNOVTECH : `site/src/config.ts`, puis **Deploy**.
