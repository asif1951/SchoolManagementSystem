#!/usr/bin/env bash
# Runs on the live server AFTER new files are uploaded (called by .github/workflows/deploy.yml).
# If a migration fails, the script stops and the site STAYS in maintenance mode, so no one
# works on a half-migrated database. Fix the problem, then run: php artisan up
set -euo pipefail

: "${DEPLOY_PATH:?DEPLOY_PATH secret is not set}"
PHP="${PHP_BIN:-php}"
cd "$DEPLOY_PATH"

if [ ! -f .env ]; then
    echo "ERROR: $DEPLOY_PATH/.env is missing. Create it on the server, then run the deploy again (see DEPLOY.md)." >&2
    exit 1
fi

# Folders Laravel needs (storage/ is never uploaded, so create it on a first deploy).
mkdir -p storage/app/public storage/logs bootstrap/cache \
         storage/framework/cache/data storage/framework/sessions storage/framework/views
chmod -R ug+rwX storage bootstrap/cache

# The package list cached by the previous release may name packages this release no longer has
# (dev packages such as laravel/pail are not shipped). It must be rebuilt before any other artisan command.
rm -f bootstrap/cache/packages.php bootstrap/cache/services.php
"$PHP" artisan package:discover

"$PHP" artisan migrate --force
"$PHP" artisan optimize:clear
"$PHP" artisan optimize
[ -e public/storage ] || "$PHP" artisan storage:link
"$PHP" artisan queue:restart
"$PHP" artisan up

# the Bangla of anything new on the website; the site is already live and a failure here changes nothing
"$PHP" artisan translate:site || echo "Translation skipped; it is retried every hour."

echo "Deployed $(date '+%Y-%m-%d %H:%M:%S')"
