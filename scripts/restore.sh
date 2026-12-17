#!/usr/bin/env bash
# ASK ASTRO restore from scripts/backup.sh output.
#
# Usage:
#   scripts/restore.sh /var/backups/ask-astro/db-20261217-020000.sql.gz \
#                      /var/backups/ask-astro/storage-20261217-020000.tar.gz
#   scripts/restore.sh --dry-run <db-file> <storage-file>
#
# DESTRUCTIVE: overwrites the configured database and storage/app.
# Requires typing the database name to confirm (skipped in dry-run).
# Rehearse on staging first; never test-restore over production.
set -euo pipefail

cd "$(dirname "$0")/.."
DRY_RUN=0
if [ "${1:-}" = "--dry-run" ]; then DRY_RUN=1; shift; fi
DB_FILE="${1:?usage: restore.sh [--dry-run] <db-file> <storage-file>}"
STORAGE_FILE="${2:?usage: restore.sh [--dry-run] <db-file> <storage-file>}"

if [ -f .env ]; then
    # shellcheck disable=SC1091
    set -a; . ./.env; set +a
fi
DB_NAME="${DB_DATABASE:-ask_astro}"
DB_USER="${DB_USERNAME:-ask_astro}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"

run() {
    if [ "$DRY_RUN" = "1" ]; then echo "[dry-run] $*"; else eval "$*"; fi
}

[ -f "$DB_FILE" ] || { echo "DB backup not found: $DB_FILE" >&2; exit 1; }
[ -f "$STORAGE_FILE" ] || { echo "Storage backup not found: $STORAGE_FILE" >&2; exit 1; }

echo "Restore db=$DB_NAME from $DB_FILE, storage from $STORAGE_FILE (dry_run=$DRY_RUN)"
if [ "$DRY_RUN" != "1" ]; then
    printf 'Type the database name (%s) to confirm destructive restore: ' "$DB_NAME"
    read -r CONFIRM
    [ "$CONFIRM" = "$DB_NAME" ] || { echo "Aborted." >&2; exit 1; }
    php artisan down --retry=60 || true
fi

case "$DB_FILE" in
    *.sql.gz)
        run "gunzip -c '$DB_FILE' | MYSQL_PWD=\"\${DB_PASSWORD:-}\" mysql -h '$DB_HOST' -P '$DB_PORT' -u '$DB_USER' '$DB_NAME'"
        ;;
    *.sqlite)
        run "cp '$DB_FILE' '${DB_DATABASE:-database/database.sqlite}'"
        ;;
    *)
        echo "Unknown DB backup format: $DB_FILE" >&2; exit 1;;
esac

run "tar -xzf '$STORAGE_FILE' -C ."
run "php artisan migrate --force"
run "php artisan config:clear && php artisan cache:clear"
if [ "$DRY_RUN" != "1" ]; then php artisan up || true; fi
echo "Restore complete. Verify /api/v1/health and finance:reconcile before reopening traffic."
