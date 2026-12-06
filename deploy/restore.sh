#!/usr/bin/env bash
# ============================================================
# Emberlyn — disaster recovery / restore
# Usage: ./restore.sh /path/to/backup-dir
# Stops the API, restores DB + media + vault, then reloads PHP-FPM.
# ============================================================
set -euo pipefail

SOURCE="${1:?Usage: restore.sh <backup-dir>}"
APP_ROOT="${APP_ROOT:-/srv/emberlyn}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_NAME="${DB_NAME:-emberlyn}"
DB_USER="${DB_USER:-root}"

echo "== Restoring Emberlyn from $SOURCE =="

echo "-> Restoring MySQL database..."
gunzip -c "$SOURCE/emberlyn.sql.gz" | mysql -h "$DB_HOST" -u "$DB_USER" "$DB_NAME"

echo "-> Restoring media + vault storage..."
mkdir -p "$APP_ROOT/backend/storage"
tar -xzf "$SOURCE/media.tar.gz" -C "$APP_ROOT/backend/storage" --exclude=vault
tar -xzf "$SOURCE/vault.tar.gz" -C "$APP_ROOT/backend/storage"

echo "-> Ensuring permissions..."
chown -R www-data:www-data "$APP_ROOT/backend/storage"

echo "-> Reloading PHP-FPM..."
systemctl reload php8.3-fpm

echo "== Restore complete. Verify vault keys match the restored DB. =="
