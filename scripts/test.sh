#!/usr/bin/env bash
# Lance les tests backend (Pest) et frontend (Vitest) dans les conteneurs.
set -euo pipefail
cd "$(dirname "$0")/.."
docker compose exec -T app php artisan test
docker compose exec -T frontend npm test
