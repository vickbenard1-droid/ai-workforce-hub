#!/usr/bin/env bash
set -euo pipefail

echo "=== AI Workforce Hub Production Deploy ==="
docker compose pull || true
docker compose up -d --build
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php artisan config:cache
docker compose exec -T app php artisan route:cache
docker compose exec -T app php artisan queue:restart
curl -fsS http://127.0.0.1:8000/api/v1/health/deep
echo "=== Deployment Verified ==="
