# INNOVPOINTAGE

Plateforme de gestion des présences et du pointage du personnel par badge QR, éditée par INNOVTECH.

| Dossier | Contenu |
| --- | --- |
| `backend/` | API Laravel 13 (PHP 8.4), routes sous `/api/v1` |
| `frontend/` | Application React + TypeScript : administration (`/admin`) et kiosque PWA (`/kiosk`) |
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
<<<<<<< HEAD
=======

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
>>>>>>> 2c46132f14e21fe3b3ae8be3792da4af3697f3b2
