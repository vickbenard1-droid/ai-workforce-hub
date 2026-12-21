# AI Workforce Hub — Production Deployment Guide (Ubuntu + Docker)

## 1. Server Requirements
- Ubuntu 22.04 / 24.04 LTS
- Docker Engine 24+ and Docker Compose v2
- TLS termination via Nginx/Caddy or Cloudflare

## 2. Environment Configuration
Configure `backend/.env` for production (never commit `.env` to source control):
```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.yourdomain.com

DB_CONNECTION=pgsql
DB_HOST=postgres
DB_PORT=5432
DB_DATABASE=ai_workforce_hub
DB_USERNAME=awh_user
DB_PASSWORD=<strong-secret>

CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
REDIS_HOST=redis

BROADCAST_CONNECTION=reverb
STRIPE_SECRET=<stripe-secret>
PAYSTACK_SECRET_KEY=<paystack-secret>
```

## 3. Launch Stack
```bash
docker compose up -d --build
docker compose exec app php artisan migrate --force
docker compose exec app php artisan config:cache
docker compose exec app php artisan route:cache
```

## 4. Services Provisioned
- `app` (PHP 8.3 FPM)
- `nginx` (API reverse proxy on port 8000)
- `queue` (Redis background worker for agent tasks)
- `reverb` (WebSocket server on port 8080)
- `frontend` (Compiled React SPA served via Nginx on port 3000)
- `postgres` (PostgreSQL 16 with persistent volume)
- `redis` (Redis 7 with persistent volume)
