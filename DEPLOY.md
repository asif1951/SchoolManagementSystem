# Automatic deploy to the live server

Every push to `main` runs `.github/workflows/deploy.yml`:

1. **Test**: runs all tests on GitHub. If any test fails, nothing is deployed.
2. **Build**: `composer install --no-dev` and `npm run build` on GitHub. The server has no composer, node or rsync, and does not need them.
3. **Backup**: dumps the live database to `~/db-backups/` on the server (15 newest kept). If the backup fails, the deploy stops.
4. **Maintenance mode**: `php artisan down`.
5. **Upload**: the release is packed with `tar`, sent over SSH and unpacked into the app folder.
   Unpacking only adds and overwrites. `.env`, `storage/`, uploaded files and the root `.htaccess`
   (which sends every request to `public/`) are not in the archive, so they are never touched.
6. **Migrate and go live**: `migrate --force`, `optimize`, `queue:restart`, `php artisan up`.

If a migration fails, the site **stays in maintenance mode** and GitHub emails you. Fix the data
(the error says what is wrong), then over SSH run `php artisan migrate --force && php artisan up`,
or press **Run workflow** on the Actions tab.

To deploy again without a new commit: GitHub → **Actions** → *Test and deploy* → **Run workflow**.

Note: the server folder is an old git clone, but it is no longer updated with `git pull` (the
server's GitHub key has no access). `git status` there will show changed files after a deploy.
That is expected; do not run `git pull` or `git checkout` there.

## One-time setup

### 1. SSH key

Make a key pair on your computer (the private key never goes into the repository):

```bash
ssh-keygen -t ed25519 -f school_deploy_key -N "" -C "github-deploy-school"
```

cPanel → **SSH Access** → **Manage SSH Keys** → **Import Key**: paste `school_deploy_key.pub`,
then **Manage** → **Authorize**.

### 2. GitHub secrets

The repository is public, so server details are kept in secrets, never in files.

Repo → **Settings** → **Environments** → **New environment** named `production` →
**Add environment secret** for each:

| Name | Value |
|---|---|
| `SSH_HOST` | the server host name (cPanel Terminal: `hostname`) |
| `SSH_PORT` | `22` |
| `SSH_USER` | the cPanel username (cPanel Terminal: `whoami`) |
| `SSH_KEY` | the private key `school_deploy_key` as one line of base64 (safest: `base64 -w0 school_deploy_key \| clip` in Git Bash, then paste), or the file contents as is |
| `DEPLOY_PATH` | the app folder, the one that holds `artisan` and `.env` |

Optional **variables** (same page, *Environment variables*):

| Name | When to set |
|---|---|
| `PHP_VERSION` | if the server's PHP is not 8.4 (`php -v` over SSH) |
| `PHP_BIN` | if `php` over SSH is not the right version, its full path |

Tip: under the `production` environment you can add **Required reviewers**, so each deploy waits
for your click before going live.

### 3. Server

- PHP extensions `zip`, `mbstring`, `pdo_mysql`, `gd`, `intl`, `bcmath` on (cPanel → **Select PHP Version** → **Extensions**).
- Queue cron (cPanel → **Cron Jobs**, every minute):
  `cd ~/APP_FOLDER && php artisan schedule:run >> /dev/null 2>&1`
  and, if there is none yet, a worker:
  `cd ~/APP_FOLDER && php artisan queue:work --stop-when-empty --max-time=55 >> /dev/null 2>&1`

## Restore a backup

```bash
gunzip < ~/db-backups/FILE.sql.gz | mysql -u DB_USER -p DB_NAME
```

## SMS module

SMS needs the two cron jobs above: `schedule:run` every minute (scheduled messages, retries, delivery checks, automatic
messages) and `queue:work --stop-when-empty` (bulk sends of more than 15 messages). A gateway posts delivery receipts to
`/sms/receipt/{token}` (the address is shown on the gateway's card in SMS Setup); no login is needed for it.
