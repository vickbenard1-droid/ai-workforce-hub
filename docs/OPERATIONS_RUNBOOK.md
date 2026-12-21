# AI Workforce Hub — Operations Runbook

## 1. Health Checks
- Basic: `GET /api/v1/health`
- Deep (DB + Cache + Storage): `GET /api/v1/health/deep` (returns HTTP `200` when healthy, `503` when degraded)

## 2. Queue & Worker Management
- Restart workers after deploy: `docker compose exec app php artisan queue:restart`
- Inspect failed jobs: `docker compose exec app php artisan queue:failed`
- Retry failed jobs: `docker compose exec app php artisan queue:retry all`

## 3. Incident Response
1. Correlate errors using the `X-Request-ID` response header and `audit_logs` table.
2. Check AI provider health via `POST /api/v1/admin/providers/{id}/health-check`.
3. If a provider is degraded, `AiModelGateway` automatically routes to the next active priority provider.
4. For database incidents, follow [DISASTER_RECOVERY_PLAN.md](file:///c:/xampp/htdocs/ai-workforce-hub/docs/DISASTER_RECOVERY_PLAN.md).
