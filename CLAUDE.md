# INNOVPOINTAGE

Application de pointage RH multi-organisation d'INNOVTECH (Cameroun) : badge QR présenté à un kiosque partagé (tablette Android, PWA), photo à l'arrivée et au départ, GPS en meilleur effort, mode hors ligne. Seuls les comptes administrateur et RH se connectent ; les employés n'ont pas de compte. Pas de paie ni de congés en v1.1.

Langue : l'utilisateur écrit en français. Interface, messages d'erreur, commits et documentation en français.

## Stack

- Backend `backend/` : Laravel 13, PHP 8.4, Sanctum en mode session SPA (cookie + CSRF), PostgreSQL 16, Redis 7 (sessions, cache, files d'attente).
- Frontend `frontend/` : React 19, Vite 8, TypeScript, Tailwind 4, TanStack Query, React Router, react-hook-form + zod, lucide-react, dexie (hors ligne), @zxing/browser (lecture QR), Vitest + Testing Library, oxlint.
- Docker Compose : `app` (artisan serve :8000), `queue`, `frontend` (Vite :5173, proxy /api et /sanctum vers app), `postgres`, `redis`, `mailpit` (:8025).
- Développement sous Windows via WSL 2 (Ubuntu) + Docker Desktop : voir `docs/installation/environnement-local-windows.md`.

## Commandes

```bash
./scripts/setup.sh                          # première installation : .env, build, composer, migrations + données de démo
docker compose up -d                        # démarrer
./scripts/test.sh                           # tous les tests
docker compose exec app php artisan test    # tests backend
docker compose exec app vendor/bin/pint     # formatage PHP
docker compose exec app vendor/bin/phpstan analyse
docker compose exec app php artisan migrate:fresh --seed
docker compose exec frontend npm test       # tests frontend
docker compose exec frontend npm run lint
docker compose exec frontend npm run build  # inclut la vérification TypeScript
```

Application : http://localhost:5173. Comptes de démo (mot de passe `Demo2026!pointage`) : admin@demo.innovpointage.local, rh@demo.innovpointage.local, et admin@b.innovpointage.local (seconde organisation, pour vérifier l'isolation).

## Règles d'architecture

- **Isolation des organisations, trois couches, toutes obligatoires :**
  1. En base : clés étrangères composites `(organization_id, id)`.
  2. Dans les modèles : le trait `BelongsToOrganization` ajoute un filtre global à partir du singleton `App\Support\CurrentOrganization`.
  3. Dans les routes : le middleware `ResolveOrganization` fixe l'organisation. Il passe avant `SubstituteBindings`, voir `bootstrap/app.php`.

  Tout nouveau modèle lié à une organisation utilise `BelongsToOrganization`. Chaque nouvelle fonctionnalité a un test qui montre qu'une autre organisation n'y accède pas (renvoie 404).
- **Identifiants :** l'API n'expose jamais les `id` internes. Elle expose seulement `public_id` (UUID) via le trait `HasPublicId`, et les Resources renvoient `id` = public_id.
- **Schéma :** il est défini dans `backend/database/sql/0N_*.sql`, chargés par les migrations. Contraintes, index partiels, EXCLUDE et triggers vivent dans ces fichiers SQL. Les fonctions s'écrivent en `CREATE OR REPLACE`. La conception de référence est dans `docs/conception/`.
  - Les `attendance_logs` sont immuables (trigger) : on corrige par un nouvel enregistrement, jamais par UPDATE.
- **Horaires :** `ScheduleResolver` donne l'horaire attendu, en UTC, pour un jour de service. Les sessions de pointage copient les heures attendues, donc modifier un horaire n'a pas d'effet rétroactif. Un horaire de nuit se termine le lendemain.
- **Code :** logique métier en plusieurs étapes dans `app/Actions`, validation dans `app/Http/Requests`, JSON dans `app/Http/Resources`. Les actions sensibles passent par `AuditLogger` (sans secrets).
- **Routes :** API sous `/api/v1`, administration sous `/api/v1/admin` (auth:sanctum + ResolveOrganization).
- **Frontend :** un dossier par module dans `src/features/<module>/`, avec `api.ts` (hooks TanStack Query) et les pages. Composants communs dans `src/components/ui/kit.tsx`. Client HTTP : `src/services/api/client.ts`.
- **Authentification :** session Sanctum (pas de jetons API pour l'admin).
  - Comptes : statuts `invited` / `active` / `disabled`. `ResolveOrganization` exige aussi `email_verified_at`, sinon il renvoie 403 `email_unverified`.
  - Jetons envoyés par e-mail (invitation, vérification) : table `user_tokens`, empreinte SHA-256 seulement, via `UserTokenService`.
  - Les autres sessions sont fermées au changement de mot de passe par le middleware `AuthenticateSession` de Sanctum.
  - Les routes de gestion des comptes sont protégées par `EnsureOrgAdmin`.
  - L'inscription libre est derrière `config('innovpointage.self_registration')` (env `INNOV_SELF_REGISTRATION`) : décision utilisateur du 7 déc. 2026, ouverte en local et fermée en production par défaut.
  - Règle de mot de passe unique : `Password::defaults()`, avec son équivalent côté React dans `features/auth/passwordRules.ts`.
- **Valeurs par défaut :** Africa/Douala, lundi à vendredi 08:00-17:00, tolérance 10 min, rétention photo 90 jours, file hors ligne 100 (alerte à 80), registre kiosque 24 h, code de jumelage 5 min.

## Tests

- Backend : classes PHPUnit dans `backend/tests` (base `innovpointage_test`). Pest est prévu (`tests/Pest.php`) mais les tests actuels sont en PHPUnit.
- Frontend : fichiers `*.test.tsx` à côté des pages.

## Avancement (planning v0.1)

- [x] L0 socle : base de données, organisations, connexion RH, isolation.
- [x] L1 référentiel RH : départements, employés, horaires, paramètres.
- [x] Authentification admin complète : inscription (interrupteur), confirmation d'e-mail, invitations, gestion des comptes, profil, mot de passe.
- [ ] L2 badges QR et kiosques (jumelage, registre). Prochain lot.
- [ ] L3 pointage en ligne (démo tablette le 22 janvier 2027).
- [ ] L4 suivi RH.
- [ ] L5 mode hors ligne.
- [ ] L6 rapports et alertes.
- [ ] L7 recette (pilote le 22 mars 2027).

Documents de conception : base de données, étude d'architecture et planification (Claude Docs, liens dans le fil du projet Claude).
