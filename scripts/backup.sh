#!/usr/bin/env bash
# ASK ASTRO backup: MySQL dump + private/public storage tarball.
#
# Usage:
#   BACKUP_DIR=/var/backups/ask-astro RETENTION_DAYS=14 scripts/backup.sh
#   scripts/backup.sh --dry-run     # print what would happen, change nothing
#
# Reads DB_* from the environment or .env (never prints the password).
# Backups contain KYC documents and wallet data: keep BACKUP_DIR
# private (0700) and copy off-server (S3/rsync) — a backup on the same
# disk is not a backup. Restore with scripts/restore.sh; rehearse on
# staging quarterly (docs/PRODUCTION.md).
set -euo pipefail

cd "$(dirname "$0")/.."
DRY_RUN=0
[ "${1:-}" = "--dry-run" ] && DRY_RUN=1

if [ -f .env ]; then
    # shellcheck disable=SC1091
    set -a; . ./.env; set +a
fi

BACKUP_DIR="${BACKUP_DIR:-storage/backups}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"
STAMP="$(date +%Y%m%d-%H%M%S)"
DB_NAME="${DB_DATABASE:-ask_astro}"
DB_USER="${DB_USERNAME:-ask_astro}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"

run() {
    if [ "$DRY_RUN" = "1" ]; then echo "[dry-run] $*"; else eval "$*"; fi
}

echo "Backup target: $BACKUP_DIR (db=$DB_NAME host=$DB_HOST retention=${RETENTION_DAYS}d dry_run=$DRY_RUN)"
run "mkdir -p '$BACKUP_DIR' && chmod 700 '$BACKUP_DIR'"

if [ "${DB_CONNECTION:-mysql}" = "sqlite" ]; then
    run "cp '${DB_DATABASE:-database/database.sqlite}' '$BACKUP_DIR/db-$STAMP.sqlite'"
else
    # Password via MYSQL_PWD env, never on the command line.
    run "MYSQL_PWD=\"\${DB_PASSWORD:-}\" mysqldump --no-tablespaces --single-transaction --quick --routines --triggers -h '$DB_HOST' -P '$DB_PORT' -u '$DB_USER' '$DB_NAME' | gzip > '$BACKUP_DIR/db-$STAMP.sql.gz'"
fi

# Storage: private uploads (KYC, proofs, lesson files) + public media.
# Excludes framework cache/sessions/logs and previous backups.
run "tar --exclude='storage/framework' --exclude='storage/logs' --exclude='storage/backups' -czf '$BACKUP_DIR/storage-$STAMP.tar.gz' storage/app"

run "sha256sum '$BACKUP_DIR/db-$STAMP.'* '$BACKUP_DIR/storage-$STAMP.tar.gz' > '$BACKUP_DIR/backup-$STAMP.sha256' 2>/dev/null || true"
run "chmod 600 '$BACKUP_DIR'/*-$STAMP.* 2>/dev/null || true"

# Retention: delete backups older than RETENTION_DAYS.
run "find '$BACKUP_DIR' -name 'db-*' -mtime +$RETENTION_DAYS -delete"
run "find '$BACKUP_DIR' -name 'storage-*' -mtime +$RETENTION_DAYS -delete"
run "find '$BACKUP_DIR' -name 'backup-*.sha256' -mtime +$RETENTION_DAYS -delete"

echo "Backup complete: $STAMP"
