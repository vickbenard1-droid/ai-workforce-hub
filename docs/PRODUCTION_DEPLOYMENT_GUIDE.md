# AI Workforce Hub — Production Deployment Guide

## 1. Target Infrastructure
- Ubuntu 24.04 LTS, Docker Engine 24+, Docker Compose v2
- PostgreSQL 16 (`pgvector/pgvector:pg16`), Redis 7, Nginx, PHP 8.3-FPM, Supervisor/Queue Worker, Laravel Reverb

## 2. Environment Setup
1. Provision `backend/.env` outside source control with `APP_ENV=production`, `APP_DEBUG=false`, strong `APP_KEY`, PostgreSQL credentials, Redis host, and live provider/payment secrets.
2. Ensure PostgreSQL and Redis ports are bound to internal Docker networks only (never public internet).

## 3. Automated Deployment
Run:
```bash
chmod +x scripts/deploy.sh
./scripts/deploy.sh
```
This builds containers, runs `php artisan migrate --force`, caches config/routes, restarts queue workers, and verifies `GET /api/v1/health/deep`.

## 4. Rollback Procedure
1. `git checkout <previous-release-tag>`
2. `docker compose up -d --build`
3. If schema rollback is required, restore pre-deploy PostgreSQL snapshot via `./scripts/restore-db.sh <backup.sql.gz>`.
