#!/usr/bin/env bash
# Runs on the live server BEFORE new files are uploaded (called by .github/workflows/deploy.yml).
# 1. Backs up the database (deploy stops if the backup fails, so migrations never run without one).
# 2. Puts the site into maintenance mode, so no one uses half-uploaded code.
set -euo pipefail

: "${DEPLOY_PATH:?DEPLOY_PATH secret is not set}"
PHP="${PHP_BIN:-php}"
mkdir -p "$DEPLOY_PATH"
cd "$DEPLOY_PATH"

if [ ! -f artisan ]; then
    echo "First deploy: no app in $DEPLOY_PATH yet, nothing to back up."
    exit 0
fi

if [ ! -f .env ]; then
    echo "ERROR: $DEPLOY_PATH/.env is missing. Create it on the server first (see DEPLOY.md)." >&2
    exit 1
fi

env_value() {
    # Reads KEY=value from .env, removing surrounding quotes.
    grep -E "^$1=" .env | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"
}

# Backups live outside the app folder so they can never be downloaded from the website.
BACKUP_DIR="$HOME/db-backups"
mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"
FILE="$BACKUP_DIR/$(env_value DB_DATABASE)-$(date +%Y%m%d-%H%M%S).sql.gz"

MYSQL_PWD="$(env_value DB_PASSWORD)" mysqldump \
    --host="$(env_value DB_HOST)" --port="$(env_value DB_PORT || echo 3306)" \
    --user="$(env_value DB_USERNAME)" \
    --single-transaction --quick --routines --no-tablespaces \
    "$(env_value DB_DATABASE)" | gzip > "$FILE"
echo "Database backup: $FILE ($(du -h "$FILE" | cut -f1))"

# Keep only the 15 newest backups.
ls -1t "$BACKUP_DIR"/*.sql.gz | tail -n +16 | xargs -r rm --

# A stale package cache (see post-deploy.sh) must not stop artisan from putting the site down.
rm -f bootstrap/cache/packages.php bootstrap/cache/services.php
"$PHP" artisan package:discover > /dev/null 2>&1 || true
"$PHP" artisan down --retry=30 || true
