# Deployment

## cPanel / WHM — automatic (current setup, same as Zirak)

Every push to `main` runs `.github/workflows/deploy.yml`: tests → production build → upload over SSH →
`deploy/release.sh` on the server. Pushes that change only `content-library/` (the hourly batches) upload the new
content and run `php artisan content:import` without maintenance mode.

### One-time setup
1. **Secrets on this repository** (GitHub → `fidatech/telegram-channel-automation` → Settings → Secrets and
   variables → Actions → New repository secret). Use the same values as Zirak if the app lives on the same
   cPanel account:

   | Secret | Value |
   |---|---|
   | `SSH_HOST` | server host name |
   | `SSH_USER` | cPanel username |
   | `SSH_PRIVATE_KEY` | private key authorised in cPanel → SSH Access |
   | `SSH_PORT` | only if not 22 |
   | `SSH_KNOWN_HOSTS` | optional, the server's host key line |
   | `CPANEL_PHP` | only if `php -v` on the server is older than 8.3, e.g. `/opt/cpanel/ea-php83/root/usr/bin/php` |

   Until `SSH_HOST`, `SSH_USER` and `SSH_PRIVATE_KEY` exist, the deploy prints a notice and changes nothing.
2. **Run the deploy** (push to `main`, or Actions → deploy → Run workflow). The first deploy:
   - creates the subdomain **automation.fida.af** → `~/automation/public` (if `fida.af` is on this cPanel account;
     otherwise add it in cPanel → Domains with that document root),
   - creates the MySQL database and user (`<prefix>automation`) with a random password and writes `.env`,
   - migrates and seeds (roles, languages, brand, 60 categories, two channels with 6 daily slots, settings),
   - imports the content library,
   - creates the admin **MASTAAN / coderxboy@gmail.com**; the password is in `~/automation-admin-login.txt`
     (readable only by the cPanel user) — log in, change it, enable 2FA, delete the file,
   - adds the cron job `* * * * * cd ~/automation && php artisan schedule:run`,
   - switches the subdomain's website PHP to 8.3+.
3. **SSL:** cPanel → SSL/TLS Status → Run AutoSSL for automation.fida.af if https doesn't work yet.

### What runs on shared hosting
- The scheduler (cron, every minute) writes a heartbeat (shown on the dashboard) and starts a bounded queue worker
  (`queue:work --stop-when-empty --max-time=55`), so no Supervisor is needed.
- Not possible on most shared hosting: headless Chrome (template rendering), FFmpeg (reels), Redis/Horizon.
  Those run on a VPS or an external worker when their phases arrive.

## Ubuntu VPS / dedicated server
- PHP 8.3+ with `mbstring intl pdo_mysql gd zip curl fileinfo openssl bcmath`, Composer, MySQL 8 or MariaDB 10.6+,
  Nginx or Apache, optional Redis.
- `git clone`, `composer install --no-dev -o`, `cp .env.example .env`, set DB values, `php artisan key:generate`,
  `php artisan migrate --seed --force`, `php artisan content:import`, `php artisan app:admin you@example.com`.
- Document root → `public/`. Cron: `* * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1`.
- Workers with Supervisor (set `QUEUE_WORKER_VIA_SCHEDULER=false`):

```ini
[program:mind-studio-publishing]
command=php /var/www/automation/artisan queue:work --queue=publishing --sleep=3 --tries=3 --max-time=3600
numprocs=1
autostart=true
autorestart=true
user=www-data
stopwaitsecs=60

[program:mind-studio-default]
command=php /var/www/automation/artisan queue:work --queue=default,images --sleep=3 --tries=3 --max-time=3600
numprocs=2
autostart=true
autorestart=true
user=www-data
stopwaitsecs=600
```

With Redis: `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`; Horizon can be added then.

## Updates, backups, recovery
- Updates = push to `main`. A failed deploy brings the site back up automatically.
- Backups: cPanel → Backup (database + home folder) until the in-app backup module (Phase 8). The content library is
  also safe in Git (`content-library/validated`).
- Disaster recovery: restore the database, redeploy, `php artisan content:import` (idempotent).
