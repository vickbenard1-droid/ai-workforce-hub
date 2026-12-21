#!/usr/bin/env bash
set -euo pipefail

BACKUP_FILE="${1:?Usage: ./scripts/restore-db.sh <path-to-sql.gz>}"
echo "Restoring PostgreSQL backup from ${BACKUP_FILE}..."
gunzip -c "$BACKUP_FILE" | docker compose exec -T postgres psql -U "${DB_USERNAME:-awh_user}" -d "${DB_DATABASE:-ai_workforce_hub}"
echo "Restore complete."
