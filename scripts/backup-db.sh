#!/usr/bin/env bash
set -euo pipefail

BACKUP_DIR="${BACKUP_DIR:-/var/backups/ai-workforce-hub}"
TIMESTAMP="$(date +%Y%m%d_%H%M%S)"
mkdir -p "$BACKUP_DIR"

echo "Creating PostgreSQL backup..."
docker compose exec -T postgres pg_dump -U "${DB_USERNAME:-awh_user}" "${DB_DATABASE:-ai_workforce_hub}" | gzip > "${BACKUP_DIR}/db_${TIMESTAMP}.sql.gz"
echo "Backup saved to ${BACKUP_DIR}/db_${TIMESTAMP}.sql.gz"
