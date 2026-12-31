# Mise en ligne d'INNOVPOINTAGE sur un VPS (Ubuntu 24.04)

Architecture : **Nginx** sert l'interface React construite et transmet `/api`, `/sanctum` et `/up` à **Laravel** (PHP 8.3-FPM). **PostgreSQL 16** garde les données, **Redis** les sessions, le cache et la file de tâches. **Supervisor** fait tourner la file de tâches, **cron** les tâches planifiées. Les e-mails partent par **Resend**. Le HTTPS est fourni par **Let's Encrypt**. Il est obligatoire : sans lui, ni la caméra de la tablette, ni l'installation des applications ne fonctionnent.

Exemple utilisé ci-dessous : `pointage.lenuxwood.com`.

## 0. Ce qu'il faut avant de commencer

- Un VPS **Ubuntu 24.04**, 2 Go de RAM au minimum (4 Go conseillés), 20 Go de disque, et un accès SSH root ou sudo.
- L'accès à la zone DNS de `lenuxwood.com` (chez le registraire ou chez Cloudflare).
- Un compte **Resend** (https://resend.com).

## 1. DNS : faire pointer le sous-domaine vers le VPS

Dans la zone DNS de `lenuxwood.com`, ajoutez :

| Type | Nom | Valeur | TTL |
|---|---|---|---|
| A | `pointage` | adresse IPv4 du VPS | 300 |
| AAAA | `pointage` | adresse IPv6 du VPS (si elle existe) | 300 |

Avec Cloudflare, laissez le nuage **gris** (« DNS only ») pendant l'installation, pour que Let's Encrypt puisse vérifier le domaine.

Vérification depuis votre PC : `nslookup pointage.lenuxwood.com` doit renvoyer l'adresse du VPS.

## 2. Resend : vérifier le domaine d'envoi

1. Resend › **Domains** › **Add domain** : saisissez `lenuxwood.com` (ou un sous-domaine dédié, par ex. `mail.lenuxwood.com`, comme le recommande Resend).
2. Resend affiche les enregistrements DNS à créer (DKIM `resend._domainkey`, SPF et MX du sous-domaine `send`). Copiez-les **tels quels** dans la zone DNS, puis cliquez **Verify**. Comptez de quelques minutes à quelques heures.
3. Resend › **API Keys** › **Create API key**, permission **Sending access**, limitée au domaine. Gardez la clé (`re_…`) : elle n'est affichée qu'une fois.
4. L'adresse d'expédition doit appartenir au domaine vérifié, par ex. `no-reply@lenuxwood.com` (ou `no-reply@mail.lenuxwood.com`).

## 3. Installation automatique du serveur

Connectez-vous au VPS en SSH, puis :

```bash
curl -fsSLO https://raw.githubusercontent.com/freddy237658/Application-de-GRH/main/scripts/serveur/installer-vps.sh
sudo DOMAINE=pointage.lenuxwood.com EMAIL_ADMIN=vous@lenuxwood.com \
     DEPOT=git@github.com:freddy237658/Application-de-GRH.git bash installer-vps.sh
```

Le dépôt étant privé, le premier lancement s'arrête et affiche une **clé SSH**. Ajoutez-la dans GitHub › dépôt › **Settings › Deploy keys › Add deploy key** (sans cocher « Allow write access »), puis relancez la même commande. Le script est prévu pour être relancé sans risque.

Si `curl` ne peut pas lire le fichier (dépôt privé), copiez `scripts/serveur/installer-vps.sh` sur le serveur avec `scp`.

Le script :

1. installe Nginx, PHP 8.3, PostgreSQL, Redis, Node.js 24, Supervisor et Certbot ;
2. ouvre le pare-feu pour SSH, HTTP et HTTPS uniquement ;
3. crée l'utilisateur `innov` et la base `innovpointage`, avec un mot de passe aléatoire gardé dans `/root/innovpointage-db-password` ;
4. clone le dépôt dans `/var/www/innovpointage` (branche `main`, ou `BRANCHE=...`) ;
5. crée `backend/.env` à partir de `backend/.env.production.example`, avec la clé d'application, le secret des badges et le mot de passe de la base ;
6. configure PHP-FPM, Nginx, la file de tâches et cron ;
7. migre la base et construit l'interface (`scripts/serveur/deployer.sh`) ;
8. demande le certificat HTTPS et redirige HTTP vers HTTPS.

> Le **secret des badges** (`INNOV_BADGE_SECRET`) ne doit jamais changer. Sinon, tous les badges imprimés deviennent invalides. Sauvegardez `backend/.env` en lieu sûr.

## 4. Brancher Resend

```bash
sudo nano /var/www/innovpointage/backend/.env
#   RESEND_API_KEY=re_xxxxxxxx
#   MAIL_FROM_ADDRESS="no-reply@lenuxwood.com"
cd /var/www/innovpointage/backend
sudo -u innov php artisan config:cache
sudo supervisorctl restart innovpointage-queue
sudo -u innov php artisan innov:mail:test vous@lenuxwood.com
```

Le message de test doit arriver en quelques secondes. Il apparaît aussi dans Resend › **Emails**.

## 5. Créer le superadministrateur INNOVTECH

Directement sur le serveur, sans passer par l'interface :

```bash
cd /var/www/innovpointage/backend
sudo -u innov php artisan innov:operator:create vous@lenuxwood.com "Votre nom"
```

La commande affiche un **mot de passe provisoire**. Connectez-vous sur `https://pointage.lenuxwood.com/innovtech/connexion`, changez le mot de passe dans **Mon compte**, puis créez la première organisation et invitez son administrateur. L'invitation part par Resend.

Le compte superadministrateur n'a accès qu'à `/innovtech`. Il est refusé sur `/login` (connexion des entreprises).

## 6. Mettre à jour l'application

Après chaque fusion dans `main` :

```bash
sudo -u innov bash /var/www/innovpointage/scripts/serveur/deployer.sh
```

L'application passe en maintenance quelques secondes pendant la migration. Les tablettes gardent leurs pointages en file et les envoient ensuite. Les applications installées se mettent à jour seules au lancement suivant.

## 7. Vérifications et entretien

- État : `https://pointage.lenuxwood.com/up` doit répondre 200.
- Journaux : `backend/storage/logs/laravel-AAAA-MM-JJ.log`, `backend/storage/logs/queue.log`, `/var/log/nginx/error.log`.
- File de tâches : `sudo supervisorctl status`.
- Certificat : renouvelé automatiquement par certbot. Pour tester : `sudo certbot renew --dry-run`.
- **Sauvegardes** (à planifier, au minimum chaque nuit) : la base (`sudo -u postgres pg_dump innovpointage | gzip > sauvegarde.sql.gz`), les photos (`backend/storage/app/private`) et `backend/.env`, copiées hors du VPS.
