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
