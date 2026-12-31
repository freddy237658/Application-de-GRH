# INNOVPOINTAGE

Application de pointage RH multi-organisation d'INNOVTECH (Cameroun) : badge QR présenté à un kiosque partagé (tablette Android, PWA), photo à l'arrivée et au départ, GPS en meilleur effort, mode hors ligne. Seuls les comptes administrateur et RH se connectent ; les employés n'ont pas de compte. Pas de paie ni de congés en v1.1.

Langue : l'utilisateur écrit en français. Interface, messages d'erreur, commits et documentation en français.

## Stack

- Backend `backend/` : Laravel 13, PHP 8.4, Sanctum en mode session SPA (cookie + CSRF), PostgreSQL 16, Redis 7 (sessions, cache, files d'attente).
- Frontend `frontend/` : React 19, Vite 8, TypeScript, Tailwind 4, TanStack Query, React Router, react-hook-form + zod, lucide-react, dexie (hors ligne), @zxing/browser (lecture QR), Vitest + Testing Library, oxlint.
- Site vitrine `site/` : Astro 7 (pages statiques, scripts TypeScript sans framework), polices Fontsource.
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
docker compose exec site npm run build       # site vitrine, http://localhost:4321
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
- **Badges (L2) :** jeton QR = `IPB1.` + HMAC-SHA256(`INNOV_BADGE_SECRET`, public_id du badge), tronqué à 32 caractères base64url (`BadgeTokenService`).
  - En base, seulement `token_hash` (SHA-256 du QR entier).
  - Le PDF est généré par dompdf (`resources/views/badges/*.blade.php`) et le QR par tc-lib-barcode en PNG. GD est requis.
  - Un seul badge actif par employé. Renouveler fait passer l'ancien à `replaced`.
- **Plateforme (superadmin) :** rôle `platform_operator` (organization_id null). Connexion séparée `POST /api/v1/platform/auth/login` (l'opérateur est refusé sur `/auth/login`), routes `/api/v1/platform` derrière `EnsurePlatformOperator`, sans organisation courante : filtrer explicitement par organization_id. Front : `features/platform`, base `/innovtech` (`VITE_PLATFORM_PATH`).
- **Kiosques (L2) :** routes dans `routes/kiosk.php`, montées hors du groupe `api` (pas de session ni de CSRF).
  - Middleware `AuthenticateDevice` : en-tête `Authorization: Device <64 car.>`, empreinte en base, puis fixe `CurrentOrganization`.
  - Sanctum n'accepte aucun jeton Bearer (`getAccessTokenFromRequestUsing` renvoie null).
  - Code de jumelage : 8 caractères, empreinte seulement, 5 min, usage unique, un seul en attente par kiosque.
  - Côté tablette : Dexie (`services/kiosk/db.ts`) garde jeton, identité, registre et `registry_valid_until`. Une réponse 401 efface tout (désenrôlement).
- **Pointage (L3) :** `AttendanceRecorder` applique les règles du cahier §4.4 (verrou consultatif par employé, idempotence par `event_uuid`, séquence unique par kiosque) et recalcule la session (retard, départ anticipé, pauses, net) à partir des événements bruts. Les refus lèvent `AttendanceRefused` (422, rien n'est écrit) ; les exceptions acceptées créent une `attendance_anomalies`. Photos : disque `local` (storage/app/private), `attendance/{org}/{Y/m}/{uuid}.jpg`, servies seulement par `/admin/attendance/logs/{uuid}/photo` (consultation auditée).
- **Suivi RH (L4) :** les pointages bruts ne sont jamais modifiés. Une correction ou un ajout est une ligne `attendance_adjustments` (motif, auteur) ; `AttendanceRecorder::timeline()` fusionne brut et corrections, `recomputeSession()` recalcule la session. `AdjustAttendanceAction` est le seul point d'entrée des régularisations. Les motifs (`attendance_justifications`) sont saisis par les RH, un seul « en attente » par pointage et par type. `innov:attendance:detect-open` (toutes les heures) crée les anomalies arrivée sans départ / pause non clôturée.
- **Hors ligne (L5) :** chaque pointage passe par la file Dexie `outbox` (`services/kiosk/offline.ts`) avant tout envoi ; `flushQueue()` l'envoie dans l'ordre des numéros avec un `batch_uuid` (`device_sync_batches`, modèle `DeviceSyncBatch`). Sans réseau, `resolveOffline()` n'utilise que le registre local valide (refus s'il est périmé). Côté serveur, `was_offline` : un refus des règles ou un badge invalide à l'heure du pointage devient un log `processing_status = conflict` (hors calculs) + anomalie `sync_conflict`, validable par `POST /admin/anomalies/{id}/accept-event` (ajout via `AdjustAttendanceAction`). `config` renvoie `last_sequence` pour reprendre la numérotation après réenrôlement. PWA : `vite-plugin-pwa` (service worker en production seulement, jamais de cache des réponses API).
- **Code PIN (secours sans badge) :** `PinService` (bcrypt, 4 chiffres tirés par le serveur, 5 erreurs = blocage 15 min). `POST /kiosk/pin/resolve` renvoie la même réponse qu'un badge + `pin_ticket` signé (HMAC app.key, employé + kiosque, valable pour un `occurred_at` entre t-60 s et t+300 s) ; `POST /kiosk/attendance` accepte `pin_ticket` à la place de `qr`. Log : `badge_id` null, `identification_method = 'pin'`, photo obligatoire pour tout type, anomalie `pin_punch`. En ligne uniquement. Admin : `POST|DELETE /admin/employees/{id}/pin`. Réglage `pin_fallback_enabled`.
- **Zone GPS :** `ZoneCheck::evaluate()` (haversine, précision prise en compte : inside / outside / imprecise / no_position) appelé par `AttendanceRecorder` avant la transition ; politique `organization_settings.geofence_policy` (off / warn / block, défaut warn). Résultat figé dans `attendance_logs.zone_status` et `zone_distance_m`, anomalie `out_of_zone`. Zone par kiosque (`devices.zone_*`, `PUT|DELETE /admin/devices/{id}/zone`), dernière position (`devices.last_*`, mise à jour par le heartbeat et les pointages). Tablette : `services/kiosk/gps.ts` (watchPosition haute précision). Carte admin : react-leaflet + tuiles OpenStreetMap, chargée à la demande (`ZoneMap.tsx`).
- **Mode rapide :** réglages `express_mode` (off / peak / always) et `express_windows` (liste « HH:MM-HH:MM ») envoyés par `/kiosk/config` ; `features/kiosk/express.ts` (`isExpressNow`) décide côté tablette. En mode rapide, `AttendanceFlow` confirme l'action proposée sans délai (sauf PIN), photo en 1 s, `finish()` affiche un bandeau et relance la lecture. `POST /kiosk/attendance/{uuid}/dispute` (30 s, même kiosque) crée l'anomalie haute `disputed_on_kiosk`, le log brut ne change pas.
- **PWA desktop :** manifeste admin généré par vite-plugin-pwa (`id: /admin`, standalone, raccourcis) ; manifeste tablette statique `public/kiosk.webmanifest` (`id: /kiosk`, fullscreen). `src/pwa/install.ts` : `selectManifest()` (appelé dans `main.tsx` et par `KioskLayout`/`AdminLayout`), capture de `beforeinstallprompt` pour le bouton « Installer l'application », `useOnline()` pour le bandeau hors connexion.
- **Production :** `docs/deploiement/vps-ubuntu.md`, `scripts/serveur/installer-vps.sh` (root, idempotent) et `deployer.sh` (utilisateur innov), `infrastructure/nginx|php|supervisor/`, `backend/.env.production.example`. E-mails : `MAIL_MAILER=resend` (paquet `resend/resend-php`), test : `php artisan innov:mail:test <email>`. Superadministrateur : `php artisan innov:operator:create <email> "<nom>"`.
  - Dokploy : `docker-compose.dokploy.yml` + `infrastructure/docker/production/` (image unique PHP 8.4-FPM Alpine + Nginx, rôles web/queue/scheduler). Les valeurs fixes sont dans le compose ; Dokploy ne fournit que DOMAIN, APP_KEY, INNOV_BADGE_SECRET, DB_PASSWORD, RESEND_API_KEY et ADMIN_*. `innov:operator:ensure` (au démarrage de web) crée le superadmin depuis ADMIN_* une seule fois. Guide : `docs/deploiement/dokploy.md`.
  - Kiosque : `POST /kiosk/badges/resolve` renvoie l'état de présence et l'action proposée ; `POST /kiosk/attendance` (multipart) enregistre. Front : `features/kiosk/AttendanceFlow.tsx`, caméra et ZXing dans `services/kiosk/camera.ts`.
- **Site vitrine :** textes dans `site/src/data`, coordonnées dans `site/src/config.ts` (vide = non affiché), jetons de style dans `site/src/styles/global.css`. Formulaire : `/api/demande` (relais Nginx ou proxy Vite) → `POST /api/v1/site/demo-requests` → notification `DemoRequested` en file, sans stockage. CSP sans script en ligne. Production : service `innov-site`, `SITE_DOMAIN`. Maquettes validées le 31 déc. 2026.
- **Traductions :** `lang/fr/*.php` (sans elles, l'API renvoyait « validation.required »).
- **Valeurs par défaut :** Africa/Douala, lundi à vendredi 08:00-17:00, tolérance 10 min, rétention photo 90 jours, file hors ligne 100 (alerte à 80), registre kiosque 24 h, code de jumelage 5 min.

## Tests

- Backend : classes PHPUnit dans `backend/tests` (base `innovpointage_test`). Pest est prévu (`tests/Pest.php`) mais les tests actuels sont en PHPUnit.
- Frontend : fichiers `*.test.tsx` à côté des pages.

## Avancement (planning v0.1)

- [x] L0 socle : base de données, organisations, connexion RH, isolation.
- [x] L1 référentiel RH : départements, employés, horaires, paramètres.
- [x] Authentification admin complète : inscription (interrupteur), confirmation d'e-mail, invitations, gestion des comptes, profil, mot de passe.
- [x] L2 badges QR (émission, PDF carte/A4, révocation, renouvellement, expiration) et kiosques (jumelage, jeton, heartbeat, registre, résolution de badge, révocation).
- [x] Espace superadministrateur INNOVTECH (branche `superadmin`) : organisations, invitation de l'administrateur, suspension.
- [x] L3 pointage en ligne : lecture QR caméra, action proposée, photo, sessions, présence en direct, journal des pointages.
- [x] L4 suivi RH : tableau de bord, retards et départs anticipés, motifs (justifications), régularisations, anomalies, fiche journée, historique employé.
- [x] L5 mode hors ligne : file locale, registre local, PWA, lots de synchronisation, conflits.
- [x] Pointage sans badge par matricule + code PIN (branche `pointage-pin`).
- [x] Zone GPS par kiosque avec politique avertir / refuser (branche `zone-gps`).
- [x] Mode rapide aux heures de pointe, avec « Pas moi » (branche `mode-rapide`).
- [x] Administration installable sur PC (PWA desktop, branche `pwa-desktop`).
- [x] Site vitrine INNOVPOINTAGE (dossier `site/`).
- [ ] Prochain lot : L6 rapports et alertes.
- [ ] L6 rapports et alertes.
- [ ] L7 recette (pilote le 22 mars 2027).

Documents de conception : base de données, étude d'architecture et planification (Claude Docs, liens dans le fil du projet Claude).
