#!/usr/bin/env bash
# ============================================================
# Emberlyn — daily backup: MySQL + media + vault (encrypted at rest)
# Run nightly via cron:  0 2 * * * /srv/emberlyn/deploy/backup.sh
# Restore with deploy/restore.sh.
# ============================================================
set -euo pipefail

BACKUP_ROOT="${BACKUP_ROOT:-/srv/emberlyn/backups}"
APP_ROOT="${APP_ROOT:-/srv/emberlyn}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_NAME="${DB_NAME:-emberlyn}"
DB_USER="${DB_USER:-root}"
DATE="$(date +%F_%H%M%S)"
DEST="$BACKUP_ROOT/$DATE"
KEEP_DAYS="${KEEP_DAYS:-30}"

mkdir -p "$DEST"

echo "== [$DATE] Starting Emberlyn backup =="

# 1) MySQL dump (schema + data), gzipped.
echo "-> Dumping MySQL database '$DB_NAME'..."
mysqldump -h "$DB_HOST" -u "$DB_USER" \
    --single-transaction --routines --triggers "$DB_NAME" \
    | gzip > "$DEST/emberlyn.sql.gz"

# 2) Media + planner attachments (chat/moments/planner/finance receipts).
echo "-> Archiving media storage..."
tar -czf "$DEST/media.tar.gz" -C "$APP_ROOT/backend/storage" --exclude=vault .

# 3) Vault — already encrypted at rest (AES-256-GCM); back up the blobs AND
#    the vault_keys table (in the SQL dump) so decryption stays possible.
echo "-> Archiving vault blobs..."
tar -czf "$DEST/vault.tar.gz" -C "$APP_ROOT/backend/storage" vault

# 4) Prune old backups.
echo "-> Pruning backups older than ${KEEP_DAYS} days..."
find "$BACKUP_ROOT" -mindepth 1 -maxdepth 1 -type d -mtime "+$KEEP_DAYS" -exec rm -rf {} +

echo "== Backup complete: $DEST =="
