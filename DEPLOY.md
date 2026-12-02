# Automatic deploy to the live server

Every push to `main` runs `.github/workflows/deploy.yml`:

1. **Test**: runs all tests on GitHub. If any test fails, nothing is deployed.
2. **Build**: `composer install --no-dev` and `npm run build` on GitHub (the server needs neither composer nor node).
3. **Backup**: dumps the live database to `~/db-backups/` on the server (15 newest kept). If the backup fails, the deploy stops.
4. **Maintenance mode**: `php artisan down`.
5. **Upload**: rsync over SSH. `.env`, `storage/` and uploaded files on the server are never touched or deleted.
6. **Migrate and go live**: `migrate --force`, `optimize`, `queue:restart`, `php artisan up`.

If a migration fails, the site **stays in maintenance mode** and GitHub emails you. Fix the data
(the error says what is wrong), then over SSH run `php artisan migrate --force && php artisan up`,
or press **Run workflow** on the Actions tab.

To deploy again without a new commit: GitHub → **Actions** → *Test and deploy* → **Run workflow**.

## One-time setup

### 1. SSH key (on your computer)

```bash
ssh-keygen -t ed25519 -f deploy_key -N "" -C "github-deploy"
```

This makes `deploy_key` (private) and `deploy_key.pub` (public).

- cPanel → **SSH Access** → **Manage SSH Keys** → **Import Key**: paste `deploy_key.pub`, then **Authorize** it.
- Keep `deploy_key` for step 3, then delete both files from your computer.

### 2. Server folder

The app lives **outside** `public_html`, for example `/home/USERNAME/school-management`.

- Create `/home/USERNAME/school-management/.env` (copy `.env.example`, set `APP_ENV=production`,
  `APP_DEBUG=false`, `APP_URL`, the cPanel database name, user and password, and an `APP_KEY`.
  Make the key locally with `php artisan key:generate --show`).
- Point the domain to the app's `public` folder. Either:
  - **A (best):** cPanel → **Domains** → set the document root to `school-management/public`; or
  - **B:** keep `public_html` and set the `PUBLIC_DIR` variable (step 3). The deploy then copies
    `build`, `fonts`, `favicon.ico` and `robots.txt` into it. Do this once by hand:
    copy `public/index.php` and `public/.htaccess` into `public_html`, change the two
    `__DIR__.'/../...'` paths in that `index.php` to `__DIR__.'/../school-management/...'`, and
    link storage: `ln -s ~/school-management/storage/app/public ~/public_html/storage`.
- Queue cron (cPanel → **Cron Jobs**, every minute):
  `cd ~/school-management && php artisan schedule:run >> /dev/null 2>&1`
  and, if not already there, a worker:
  `cd ~/school-management && php artisan queue:work --stop-when-empty --max-time=55 >> /dev/null 2>&1`

### 3. GitHub settings

Repo → **Settings** → **Environments** → **New environment** named `production`. In it:

**Secrets**

| Name | Value |
|---|---|
| `SSH_HOST` | server host name or IP (from cPanel) |
| `SSH_PORT` | SSH port (often `22`; some hosts use e.g. `21098`) |
| `SSH_USER` | cPanel username |
| `SSH_KEY` | the full contents of `deploy_key` (private key) |
| `DEPLOY_PATH` | `/home/USERNAME/school-management` |

**Variables** (all optional)

| Name | When to set |
|---|---|
| `PHP_VERSION` | the server's PHP version, e.g. `8.3` (default `8.2`). Check with `php -v` over SSH. |
| `PHP_BIN` | if `php -v` over SSH is not 8.2+, the full path, e.g. `/opt/cpanel/ea-php83/root/usr/bin/php` |
| `PUBLIC_DIR` | only for option B above, e.g. `/home/USERNAME/public_html` |

Tip: under the `production` environment you can add **Required reviewers**, so each deploy waits
for your click before going live.

## Restore a backup

```bash
gunzip < ~/db-backups/FILE.sql.gz | mysql -u DB_USER -p DB_NAME
```
