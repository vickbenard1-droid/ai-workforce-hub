# AI Workforce Hub — Disaster Recovery Plan

- **Recovery Point Objective (RPO):** <= 1 hour (automated hourly/daily PostgreSQL dumps + WAL archiving in production)
- **Recovery Time Objective (RTO):** <= 30 minutes

## 1. Automated Backups
- Database: Run `./scripts/backup-db.sh` via cron (encrypted off-site sync to S3/GCS recommended).
- Files: Sync `backend/storage/app/private` (knowledge documents & deliverables) to versioned object storage.

## 2. Restoration Procedure
1. Provision clean Ubuntu/Docker host and restore `backend/.env` from secrets manager.
2. Start PostgreSQL & Redis: `docker compose up -d postgres redis`.
3. Restore DB: `./scripts/restore-db.sh /var/backups/ai-workforce-hub/db_YYYYMMDD_HHMMSS.sql.gz`.
4. Start application stack: `./scripts/deploy.sh`.
5. Verify `GET /api/v1/health/deep` returns `200 healthy` and run smoke tests.

*Note: Non-production restoration drill must be executed on the target Ubuntu/Docker host before public launch.*
