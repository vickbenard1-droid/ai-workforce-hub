# AI Workforce Hub — Installation Guide

## Prerequisites
- **PHP**: 8.3+ (`pdo_pgsql`, `pdo_sqlite`, `openssl`, `mbstring`, `curl`, `intl`, `zip`)
- **Composer**: 2.x
- **Node.js**: 20+ / npm 10+
- **Production Infrastructure**: Docker & Docker Compose (Ubuntu 22.04/24.04 LTS), PostgreSQL 16, Redis 7

## 1. Local Development Setup

### Backend (Laravel API)
```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve --port=8000
```

### Frontend (React + TypeScript + Tailwind CSS)
```bash
cd frontend
npm install
npm run dev
```

The frontend runs on `http://localhost:5173` and proxies `/api/*` requests to `http://127.0.0.1:8000`.

## 2. Seeded Test Accounts
After running `php artisan migrate:fresh --seed`, the following accounts are available:

| Role | Email | Password | Workspace |
| --- | --- | --- | --- |
| Super Administrator | `admin@aiworkforcehub.com` | `AdminPass123!` | Platform Admin |
| Business Owner #1 | `adaeze@acmefintech.com` | `Password123!` | Acme FinTech Ltd (Pro) |
| Business Owner #2 | `liam@novahealth.io` | `Password123!` | Nova Health Systems (Starter) |

## 3. Running Automated Tests
```bash
cd backend
php artisan test
```
