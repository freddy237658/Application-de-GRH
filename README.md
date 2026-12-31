# INNOVPOINTAGE

Plateforme de gestion des présences et du pointage du personnel par badge QR, éditée par INNOVTECH.

| Dossier | Contenu |
| --- | --- |
| `backend/` | API Laravel 13 (PHP 8.4), routes sous `/api/v1` |
| `frontend/` | Application React + TypeScript : administration (`/admin`) et kiosque PWA (`/kiosk`) |
| `site/` | Site vitrine (Astro, pages statiques) |
| `infrastructure/` | Images Docker et configuration Nginx |
| `docs/` | Conception (schéma de la base), API, installation, procédures |
| `scripts/` | Installation et tests |

## Démarrage rapide

Guide complet pour Windows : [docs/installation/environnement-local-windows.md](docs/installation/environnement-local-windows.md).

```bash
./scripts/setup.sh      # premier démarrage
docker compose up -d    # les fois suivantes
./scripts/test.sh       # tests backend et frontend
```

| Service | Adresse |
| --- | --- |
| Administration | http://localhost:5173/admin |
| Kiosque | http://localhost:5173/kiosk |
| Site vitrine | http://localhost:4321 |
| API | http://localhost:8000/api/v1/health |
| E-mails de test (Mailpit) | http://localhost:8025 |

## Références

- Cahier des charges INNOVPOINTAGE v1.1
- Schéma de la base v0.1 : [docs/conception/schema_v0.1.sql](docs/conception/schema_v0.1.sql)

## Comptes de démonstration (local uniquement)

Créés par `php artisan migrate:fresh --seed` :

| Compte | Mot de passe | Organisation |
| --- | --- | --- |
| admin@demo.innovpointage.local | Demo2026!pointage | INNOVTECH Démo (administrateur) |
| rh@demo.innovpointage.local | Demo2026!pointage | INNOVTECH Démo (RH) |
| admin@b.innovpointage.local | Demo2026!pointage | Organisation Test B, pour vérifier l'isolation |

Créer une vraie organisation (provisionnement INNOVTECH) :

```bash
docker compose exec app php artisan innov:organization:create "Nom de l'organisation" admin@exemple.cm "Nom de l'admin"
```

## Comptes et authentification

| Parcours | Page | Détail |
| --- | --- | --- |
| Connexion | `/login` | Session sécurisée (cookie + CSRF), 5 essais par minute, option « Rester connecté » |
| Mot de passe oublié | `/forgot-password` puis `/reset-password` | Lien valable 60 min, même réponse que l'adresse existe ou non |
| Inscription d'une organisation | `/register` | Crée l'organisation et son administrateur. **Interrupteur `INNOV_SELF_REGISTRATION`** : `true` en local, à laisser `false` en production tant qu'INNOVTECH ne l'ouvre pas |
| Confirmation de l'e-mail | `/verify-email` | Obligatoire après l'inscription ou un changement d'adresse, lien valable 48 h |
| Invitation RH / admin | Utilisateurs > Inviter, puis `/accept-invitation` | La personne choisit son mot de passe, lien valable 7 jours, renvoyable |
| Gestion des comptes | `/admin/users` | Rôle, désactivation, réactivation (administrateurs seulement ; on ne peut ni se rétrograder ni se désactiver) |
| Mon compte | `/admin/profile` | Nom, e-mail (avec mot de passe), mot de passe, déconnexion des autres appareils |

Règle de mot de passe : 10 caractères minimum, avec lettres et chiffres. Changer de mot de passe déconnecte les autres appareils.

En local, les e-mails arrivent dans Mailpit : http://localhost:8025.

## Badges QR et kiosques (lot L2)

| Écran | Ce qu'on y fait |
| --- | --- |
| Badges QR (`/admin/badges`) | Voir qui a un badge actif, expiré, révoqué ou aucun ; créer, renouveler, révoquer (avec motif) ; imprimer un badge ou une sélection en PDF |
| Fiche employé | Badge en cours, historique, impression |
| Kiosques (`/admin/devices`) | Créer un kiosque, afficher son code de jumelage (8 caractères, 5 minutes, usage unique), voir l'état en ligne, la version et la file en attente, révoquer |
| Tablette (`/kiosk`) | Saisir le code de jumelage ; la tablette garde son jeton et le registre des badges dans le navigateur (IndexedDB) |

**Formats PDF :** carte CR80 (54 × 85,6 mm, une par page) pour imprimante à cartes, ou A4 (9 cartes par feuille, traits de coupe). Imprimer à 100 %.

**Sécurité des QR :**
- Le QR contient un identifiant opaque (`IPB1.` + 32 caractères, 192 bits), sans aucune donnée personnelle.
- La base ne garde que son empreinte SHA-256.
- Le jeton est recalculé à l'impression à partir du secret `INNOV_BADGE_SECRET` : à définir une fois en production et à ne jamais changer, sinon tous les badges imprimés deviennent invalides.
- Un QR imprimé peut être photocopié : un badge perdu doit être révoqué.

**Kiosque :**
- Il s'authentifie par l'en-tête `Authorization: Device <jeton>` sur `/api/v1/kiosk/*` uniquement. La révocation coupe l'accès immédiatement.
- La tâche `innov:badges:expire` (planifiée chaque nuit à 1 h) passe les badges arrivés à échéance en « expiré ». En production, lancez `php artisan schedule:work` ou une tâche cron.

## Espace superadministrateur INNOVTECH

- Connexion distincte : **`/innovtech/connexion`** (les entreprises se connectent sur `/login`). L'adresse peut être changée au build avec `VITE_PLATFORM_PATH`.
- L'API correspondante est sous `/api/v1/platform` : un superadministrateur est refusé sur `/login`, et un compte d'entreprise est refusé sur la console.
- Le superadministrateur crée une organisation et invite son administrateur par e-mail. Il peut modifier ses coordonnées, inviter un autre administrateur, renvoyer une invitation, et suspendre (avec un motif) ou réactiver l'organisation.
- Une suspension coupe immédiatement les sessions, les connexions et les kiosques de l'organisation.
- Pour créer un compte : `php artisan innov:operator:create email@innovtech.cm "Nom"`, qui affiche un mot de passe provisoire.
- En local, le compte de démo est `superadmin@innovtech.local` / `Demo2026!pointage`.

## Pointage sur la tablette (lot L3)

- La tablette jumelée ouvre la caméra frontale (`/kiosk`). L'employé présente son badge, le kiosque propose l'action attendue : arrivée, pause, retour ou départ. Il peut aussi choisir une autre action autorisée.
- Une photo est prise en direct à l'arrivée et au départ (JPEG 640×480). Elle est stockée en privé et n'est visible que par l'administration, chaque consultation étant tracée.
- Les règles du cahier sont appliquées : pas de double arrivée, pas de pause sans arrivée, départ sans arrivée accepté avec anomalie, horaires de nuit, retard et dépassement de tolérance, départ anticipé, temps net.
- Côté administration : **Présence en direct** (`/admin/presence`) et **Pointages** (`/admin/attendance`), avec les photos.
- Le mode hors ligne (file d'attente sur la tablette) arrive au lot L5. En L3, si le réseau coupe, le pointage est refusé et l'employé réessaie.

## Suivi RH (lot L4)

- **Tableau de bord** (`/admin`) : présents, en pause, partis, pas encore pointés, retards du jour, anomalies et motifs à traiter, état des kiosques.
- **Retards et départs** (`/admin/punctuality`) : liste par période, avec l'état du motif. Les RH saisissent le motif donné par l'employé (jamais au kiosque).
- **Justifications** (`/admin/justifications`) : motifs à accepter ou rejeter, et historique des régularisations.
- **Anomalies** (`/admin/anomalies`) : prise en charge, résolution ou abandon avec une note obligatoire.
- **Fiche journée** : chronologie d'une journée, photos, correction d'un pointage ou ajout d'un pointage oublié. Le pointage du kiosque reste intact, la correction s'ajoute avec son motif et son auteur, et les calculs sont refaits.
- **Fiche employé** : historique mensuel des présences.
- Une tâche planifiée (`php artisan innov:attendance:detect-open`, toutes les heures) signale les arrivées sans départ et les pauses non clôturées.

## Mode hors ligne (lot L5)

- La tablette est une application installable (PWA) : une fois ouverte en ligne, elle redémarre sans réseau.
- Sans réseau, le badge est vérifié avec la liste locale des badges (rechargée toutes les 15 minutes, valable 24 h). Si cette liste a plus de 24 h, la tablette refuse le pointage et renvoie vers les RH (une révocation récente pourrait être inconnue).
- Chaque pointage est d'abord écrit sur la tablette, photo comprise, puis envoyé. Sans réseau, il attend : 100 pointages au plus, alerte à 80, jamais d'effacement. L'envoi reprend toutes les 30 secondes et au retour du réseau, dans l'ordre, sans doublon.
- Le serveur revérifie tout. Un pointage hors ligne refusé par les règles (double arrivée, badge révoqué avant le pointage…) n'est pas perdu : il devient un **conflit** dans **Anomalies**, que les RH valident ou écartent avec une note. Un badge révoqué après le pointage ne le remet pas en cause.
- L'écart d'horloge de la tablette, mesuré au dernier contact, accompagne chaque pointage hors ligne (horloge suspecte au-delà de 2 minutes).
- **Synchronisations** (`/admin/synchronisations`) : file en attente par kiosque, lots reçus, conflits.
- Pour essayer la version installable en local : `npm run build && npm run preview` (port 4173), puis ouvrir `http://localhost:4173/kiosk`.

## Pointage sans badge : matricule et code PIN

- Pour un badge oublié ou perdu. Sur la fiche employé, **Code PIN de secours** › **Créer un code** : le serveur tire un code à 4 chiffres, affiché une seule fois, à remettre en main propre. **Nouveau code** remplace l'ancien, **Retirer** le supprime.
- Sur la tablette : **Pas de badge ? Matricule et code**, puis le matricule et le code. La photo est alors obligatoire pour chaque pointage (pauses comprises) et chaque pointage apparaît dans **Anomalies** (« Pointage par code PIN ») et porte l'étiquette « code PIN » dans le journal.
- 5 codes faux bloquent le code 15 minutes. Le message ne dit jamais si le matricule existe.
- En ligne seulement : les codes ne quittent jamais le serveur.
- Désactivable dans **Paramètres** (« Pointage de secours par matricule et code PIN »).

## Zone GPS des kiosques

- La position enregistrée est celle de la **tablette**, pas de l'employé. Sur la tablette, autorisez la localisation pour le navigateur (le site doit être en HTTPS). La position est suivie en continu, avec le GPS si la tablette en a un, et envoyée aussi au signal de vie toutes les minutes.
- **Kiosques** › **Zone** : cliquez sur la carte (OpenStreetMap) ou sur « Centrer sur la tablette », puis réglez le rayon (150 m par défaut). La colonne « Zone GPS » indique si la tablette est dans sa zone.
- **Paramètres** › « Pointage hors de la zone du kiosque » : accepter et signaler (par défaut), refuser, ou ne pas contrôler. Un pointage hors zone est marqué « hors zone » dans le journal et crée l'anomalie « Kiosque hors de sa zone ».
- La précision annoncée par le GPS est prise en compte : une mesure trop floue n'accuse personne. Sans position, le pointage n'est jamais bloqué (en mode « refuser », il est seulement signalé). Hors ligne, un pointage refusé pour la zone devient un conflit à trancher par les RH.

## Mode rapide (affluence)

- **Paramètres** › « Mode rapide » : aux heures de pointe (par défaut 07:30-08:30 et 16:30-17:30, au fuseau de l'entreprise), toujours, ou jamais.
- En mode rapide, l'action évidente (arrivée le matin, départ le soir) part dès la lecture du badge, la photo est prise en 1 seconde, et le message reste en bandeau pendant que la caméra lit le badge suivant. Mesuré en essai réel : une personne toutes les 3 secondes environ.
- Quand l'action n'est pas évidente, ou pour un pointage par code PIN, la tablette laisse choisir comme d'habitude.
- **Pas moi / annuler** : visible 5 secondes sous le message (accepté par le serveur jusqu'à 30 secondes). Le pointage n'est pas effacé : il est signalé dans Anomalies (« Contesté sur la tablette »), et les RH le corrigent par une régularisation.

## Application installable sur PC (PWA desktop)

- Deux applications sur le même site : **INNOVPOINTAGE** (administration, fenêtre normale, départ sur `/admin`) et **Pointage** (tablette, plein écran, départ sur `/kiosk`, manifeste `public/kiosk.webmanifest`).
- Sur PC avec Chrome ou Edge : bouton **Installer l'application** en bas du menu de l'administration (ou icône d'installation dans la barre d'adresse). L'application obtient une icône sur le bureau et dans le menu Démarrer, une fenêtre sans barre d'adresse, et des raccourcis (clic droit sur l'icône) : Présence en direct, Pointages, Anomalies, Employés.
- Mises à jour automatiques : la nouvelle version est chargée au lancement suivant. Aucune donnée n'est copiée sur le PC (seuls les écrans sont en cache) ; un bandeau prévient quand le PC est hors connexion.
- Condition : site servi en HTTPS (ou `localhost` en développement). Pour essayer : `npm run build && npm run preview`, puis `http://localhost:4173/admin`.

## Site vitrine

- Dossier `site/` : pages `/`, `/demonstration/`, `/secteurs/`, `/innovtech/`. Textes et exemples dans `site/src/data/`.
- **Téléphone, WhatsApp, e-mail, adresse et présentation d'INNOVTECH** : `site/src/config.ts`. Une valeur vide n'est pas affichée.
- Le formulaire « Demander une démonstration » envoie un e-mail à `INNOV_CONTACT_EMAIL`, ou aux superadministrateurs actifs si la variable est vide. Rien n'est gardé en base ; 5 demandes par heure et par adresse IP.
- Mise en ligne : [docs/deploiement/dokploy.md](docs/deploiement/dokploy.md), section 8.

## Mise en production

Guide complet : [docs/deploiement/vps-ubuntu.md](docs/deploiement/vps-ubuntu.md) (VPS Ubuntu 24.04, sous-domaine, Resend, superadministrateur). Scripts : `scripts/serveur/installer-vps.sh` (première installation) et `scripts/serveur/deployer.sh` (mises à jour).
