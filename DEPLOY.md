# Production Deployment Runbook — Apna Invoice

This is a hand-off checklist for taking the app from local dev to a live
production server. Follow top-to-bottom on a fresh box.

## Server prerequisites

- **PHP 8.2+** with extensions: `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, `zip`.
- **Composer 2.x**.
- **Node 20+** and `npm` for the Vite build.
- **MySQL 8.0+** (or MariaDB 10.6+). SQLite works but is not recommended for production.
- **A cron-capable host** (any Linux VM is fine).
- **SMTP credentials** from a provider whose `MAIL_FROM_ADDRESS` domain is verified (AWS SES, Mailgun, SendGrid, Google Workspace SMTP, Zoho Mail, etc.).

## First deploy

### 1. Clone and install dependencies

```bash
git clone <repo> /var/www/apna-invoice
cd /var/www/apna-invoice
composer install --optimize-autoloader --no-dev
npm ci
npm run build
```

### 2. Environment file

```bash
cp .env.example .env
php artisan key:generate        # sets APP_KEY; mandatory, breaks signed URLs + sessions without it
```

Edit `.env`:

| Setting                       | Production value                                           |
|-------------------------------|------------------------------------------------------------|
| `APP_ENV`                     | `production`                                               |
| `APP_DEBUG`                   | `false`                                                    |
| `APP_URL`                     | `https://your-domain.com`                                  |
| `APP_TIMEZONE`                | `Asia/Kolkata` (already defaulted)                         |
| `SESSION_SECURE_COOKIE`       | `true`                                                     |
| `LOG_STACK`                   | `daily`                                                    |
| `LOG_LEVEL`                   | `warning` (reduces log noise; keep `debug` while testing)  |
| `DB_CONNECTION`               | `mysql`                                                    |
| `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | your MySQL creds                |
| `MAIL_MAILER`                 | `smtp` (not `log`)                                         |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | your SMTP creds                |
| `MAIL_FROM_ADDRESS`           | a sender address verified with your provider               |
| `MAIL_FROM_NAME`              | `"Apna Invoice"` (or company-appropriate)                  |
| `CONTACT_TO_EMAIL`            | inbox that receives /contact form submissions (optional)   |
| `TURNSTILE_SITE_KEY`          | from https://dash.cloudflare.com/?to=/:account/turnstile   |
| `TURNSTILE_SECRET_KEY`        | same dashboard                                             |
| `REMINDERS_ENABLED`           | `true` (or `false` to mute auto-reminders temporarily)     |
| `REMINDERS_SEND_HOUR`         | `8` (8am IST default)                                      |

> ⚠️ **Turnstile is mandatory in production.** The captcha rule fails closed
> when `APP_ENV=production` and either key is blank, which blocks all
> login / register / forgot-password attempts.

### 3. Database

```bash
php artisan migrate --force     # runs every migration, including the legacy paid_amount back-fill
```

### 4. Storage symlink

```bash
php artisan storage:link        # required — logos + signatures render via public/storage
```

### 5. Build caches

Run these after every deploy — they're fast and materially reduce per-request latency:

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
```

> If you ever edit a route / view / config and don't see the change, run
> `php artisan optimize:clear --except=cache` to flush the caches.

### 6. File-system permissions

```bash
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwx storage bootstrap/cache
```

### 7. Bootstrap the first super-admin

```bash
php artisan app:make-super-admin you@yourcompany.com
```

The named user must have already signed up through `/register`. Use
`--revoke` to undo. Super-admins see the `/admin` panel, platform-wide
stats, and can impersonate any user (there's a visible banner for that).

### 8. Cron — drives reminders and backups

Add to the `www-data` user's crontab (`sudo crontab -u www-data -e`):

```cron
* * * * * cd /var/www/apna-invoice && php artisan schedule:run >> /dev/null 2>&1
```

Just that one line — Laravel's internal scheduler dispatches every
defined job (`backup:database` nightly, `invoices:send-reminders` daily at `REMINDERS_SEND_HOUR`,
`backups:send-weekly` on Sundays at 07:00 IST).

Verify after 1 minute:

```bash
php artisan schedule:list       # shows every scheduled task + next run time
```

### 9. Queue worker (optional today, required later)

Today's mailables run synchronously (they `use Queueable` but don't
`implements ShouldQueue`), so no worker is strictly needed. If any
mailable is upgraded to `ShouldQueue` — or you want scheduled backups
to not block the scheduler — add a supervisord / systemd service:

```ini
[program:apna-invoice-queue]
command=/usr/bin/php /var/www/apna-invoice/artisan queue:work --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
user=www-data
numprocs=1
```

### 10. Reverse-proxy & HTTPS

The app believes `X-Forwarded-*` headers only from this machine by default
(`config/trustedproxy.php`), which is right for nginx with php-fpm on the same
server. If Cloudflare or a load balancer sits in front, set `TRUSTED_PROXIES`
in `.env` to its addresses or ranges, separated by commas, run
`php artisan config:cache`, and make sure it forwards
`X-Forwarded-Proto: https` and `X-Forwarded-For: <client-ip>` so signed
invoice-share URLs validate and rate-limit buckets work per client.

Without it, every visitor behind the proxy shares one login limit. Avoid
`TRUSTED_PROXIES=*` unless only the proxy can reach the server: anyone else
could send a false address and avoid the login limit.

### 11. Performance & SEO server config (nginx)

`public/.htaccess` carries gzip, immutable asset caching and the
www/http → https-apex 301, but those are **Apache-only** — this stack
runs nginx, so they are ignored in production. Fold
[`docs/nginx-performance-seo.conf`](docs/nginx-performance-seo.conf) into
your `server` block to get the same wins (compression alone takes the
~213 KB home page to ~30 KB on the wire). The app already forces every
generated URL to `APP_URL` in production (`AppServiceProvider`), so make
sure `APP_URL=https://apnainvoice.com` is set — canonicals, `og:url`,
the sitemap and signed links all derive from it.

## Daily operations

### Monitoring

| What to watch                         | Where                                           |
|---------------------------------------|-------------------------------------------------|
| Errors                                | `storage/logs/laravel-YYYY-MM-DD.log`           |
| Queued / failed jobs                  | `jobs` and `failed_jobs` tables                 |
| Scheduled task runs                   | `schedule:list` + cron mail / log output        |
| Bounced outbound email                | Your SMTP provider dashboard                    |
| Unhealthy app                         | Hit `GET /up` (Laravel's built-in health route) |

Consider wiring an exception tracker — Sentry, Bugsnag, or Flare — to
`config/logging.php`; a Slack channel for `error`-level logs is a
5-minute win.

### Backups

- **App data**: users can opt into the weekly auto-backup in
  `Profile → Backups`, or download on demand. That backup is a CSV ZIP of
  their own account — not a full DB dump.
- **Whole database**: `php artisan backup:database` runs every night at
  01:30 from the scheduler (section 8), needs `mysqldump`, and keeps 14 days in
  `storage/app/db-backups/`. The admin overview shows when the last one was
  made and turns red when it is late. To restore:

  ```bash
  php artisan down
  gunzip -c storage/app/db-backups/db-<date>.sql.gz | mysql -u <user> -p <database>
  php artisan up
  ```

- **A copy elsewhere**: these files are on the same server. Also turn on your
  hosting provider's server snapshots, or copy `storage/app/db-backups` and
  `storage/app/public` (logos and signatures) to another machine.

### Emergency switches

| Situation                                  | Action                                               |
|--------------------------------------------|------------------------------------------------------|
| Reminder flood going out                   | Set `REMINDERS_ENABLED=false` and re-cache config    |
| Mail provider down                         | Set `MAIL_MAILER=log` temporarily so auth still works |
| Need to take the site offline              | `php artisan down --render="errors::503"`           |
| Bring it back                              | `php artisan up`                                     |

## Watch on the next deploy

This release adds response security headers (`app/Http/Middleware/SecurityHeaders.php`),
which is the change most likely to break something silently: a Content-Security-Policy
blocks resources in the *browser*, so the server logs stay clean while a page quietly
loses a script or a font.

Checked before release: every external host the app loads is on the allowlist
(fonts.bunny.net, googletagmanager, google-analytics, challenges.cloudflare.com), and
23 routes were swept with zero CSP violations. Two things that could still bite:

- **Tags added inside the GTM container.** Anything GTM injects from a host not on the
  allowlist will be blocked. If a marketing tag stops reporting, this is why.
- **`/gst-calculator/embed` is deliberately exempt** from the framing restriction so
  third-party sites can still iframe it. `SecurityHeadersTest` asserts this; if that
  test is ever "fixed" by removing the exemption, partner embeds go blank.

To confirm after deploying: open the site, check the browser console for `Refused to
load`, and load the embed inside a third-party page.

Rollback for the headers alone is one line - remove `SecurityHeaders::class` from the
`web` group in `bootstrap/app.php` and run `php artisan optimize:clear --except=cache`. No migration
or data change is involved.

## Subsequent deploys

The easy way is `bash deploy.sh` on the server. It finds the PHP version the
website runs on (from this site's nginx config, or `DEPLOY_PHP_VERSION=8.2` in
`.env` if you want to set it yourself), runs Composer and artisan with that
PHP, and stops before going live if the installed packages don't load.

It also protects users from a bad deploy:

- Before migrating it backs up the database to
  `storage/app/deploy-backups/` (the five most recent are kept). MySQL needs
  `mysqldump` on the server. No backup, no migration; set
  `DEPLOY_SKIP_DB_BACKUP=true` in `.env` only if you take your own dump first.
- If any step fails, the version that was running before is put back
  automatically. If a migration failed part way, the database is restored
  from that backup first.
- After going live it opens `/up` and `/login`. A 5xx there puts the previous
  version back. If the server can't reach its own URL it only warns; open the
  site and check it yourself.

Migrations must stay additive (new columns, new tables, data fixes that only
fill in). That is what lets the old code run on the new schema when a deploy
is rolled back after going live.

### A deploy failed

Read the last `[WARN]`/`[ERROR]` lines of the deploy output.

- **"The previous version is live again"**: users are on the old version and
  nothing is lost. Fix the error shown above it and deploy again.
- **"The site stays in maintenance mode"**: the script could not undo things
  by itself. Users see the "back soon" page. In the app folder:

  ```bash
  git log -1 --oneline                       # what is checked out now
  git reset --hard <previous commit>         # the one the deploy printed as "A -> B"
  php8.2 $(which composer) install --no-dev --optimize-autoloader
  # only if a migration failed part way (the message names the file):
  gunzip -c storage/app/deploy-backups/db-<stamp>.sql.gz | mysql -u <user> -p <database>
  php8.2 artisan optimize:clear --except=cache && php8.2 artisan optimize
  sudo systemctl restart php8.2-fpm
  php8.2 artisan up
  ```

- **"Could not back up the database"**: nothing was changed. Install the MySQL
  client (`sudo apt install mysql-client`) and deploy again.

By hand:

> **Never run `composer update` on the server.** Always `composer install`,
> which installs the exact versions in `composer.lock`. An update run with a
> newer command-line PHP than the website uses is what takes the whole site
> down with "Composer detected issues in your platform".

```bash
git pull
composer install --optimize-autoloader --no-dev
npm ci && npm run build
php artisan migrate --force
php artisan optimize:clear --except=cache
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

If you have a zero-downtime setup (Envoy / Deployer / Forge), point at a
new release dir, run the above, and swap the symlink. Otherwise a ~1s
window during `optimize:clear`/`cache` is expected.

## Troubleshooting quick-refs

- **Every page shows "Composer detected issues in your platform: Your
  Composer dependencies require a PHP version >= 8.4.1"**: the `vendor`
  folder on the server doesn't match `composer.lock`. Usually someone ran
  `composer update` there with a newer command-line PHP, which pulled in
  Symfony 8 (needs PHP 8.4). The lock file only needs PHP 8.2. Fix, in the
  app folder:

  ```bash
  php -v                                   # command-line PHP
  ls /run/php/                             # phpX.Y-fpm.sock = the website's PHP
  git checkout -- composer.lock
  php8.2 $(which composer) install --no-dev --optimize-autoloader   # use the website's version
  php8.2 artisan optimize:clear --except=cache && php8.2 artisan optimize
  sudo systemctl restart php8.2-fpm
  ```

  Or just run `bash deploy.sh`, which does the same. `composer.json` pins
  Composer's platform to PHP 8.2, so a future `composer update` can't pull
  in 8.4-only packages again (unless `--ignore-platform-reqs` is used; don't).

- **"Page expired (419)"** after login: session cookie domain mismatch.
  Check `SESSION_DOMAIN` matches your actual domain, and `APP_URL` is set.
- **Signed URL 403**: APP_KEY changed between link creation and visit, or
  proxy isn't forwarding `X-Forwarded-Proto: https`. The URL is bound to
  the exact hostname it was generated against.
- **Captcha blocks every login**: `TURNSTILE_SITE_KEY` / `TURNSTILE_SECRET_KEY`
  missing in production .env — by design (fails closed).
- **No logos on invoice PDF**: `php artisan storage:link` wasn't run.
- **Reminders / backups never fire**: cron isn't installed, or `schedule:run`
  is running as a user without write access to `storage/framework`.
- **Invoice PDF spills to 2 pages**: we already trimmed the meta strip;
  remaining long invoices may need fewer line items or shorter terms.

## Online payment (Razorpay)

Customers pay on the Subscription page and the subscription starts by itself.

1. In the Razorpay dashboard, Account & Settings, Websites & API keys: add this
   server's public IPv4 address to the IP whitelist. Live keys are refused from
   any other address. The keys are shared with our other websites, so never
   press "Rotate secret" without changing it on those servers too.
2. Webhooks: add `https://apnainvoice.com/api/razorpay/webhook` with the events
   `payment.captured`, `order.paid`, `refund.processed`, `payment.dispute.created`
   and `payment.dispute.lost`, and a secret you make up. The last three email the
   admins when money goes back outside Apna Invoice.
3. In the server's `.env`:

       RAZORPAY_KEY_ID=rzp_live_...
       RAZORPAY_KEY_SECRET=...
       RAZORPAY_WEBHOOK_SECRET=<the secret from step 2>

4. `php artisan config:cache`, then `php artisan plan:orders --test`. It says
   whether Razorpay accepts this server.

Without the webhook a payment still counts at once when the page stays open; if
the customer closed it, `plan:orders` finds it within 5 minutes (needs the
scheduler). Refund from Admin, Subscriptions, Payments: that sends the money back
and makes the credit note. Razorpay pays refunds from its balance: if that is
lower than the refund, the page says how much is missing. To switch online payment off, empty the two keys: the
page goes back to UPI below.

## Monthly plan (UPI)

Add these to the server's `.env`, then run `php artisan config:cache`:

    BILLING_UPI_ID=<the UPI ID of the QR code>

With `BILLING_UPI_ID` empty the plan is off and nobody is limited.

1. `php artisan migrate --force`. Accounts registered before 1 January 2027 need
   no plan until 31 March 2027; later ones get 20 invoices and 20 quotations. The
   dates are in `config/billing.php` and go by the day the account was made.
2. `php artisan plan:emails --notice --dry-run` lists who would be told about it.
   Without `--dry-run` it sends the email, once per account.
3. Renewal emails go out daily from the scheduler (`php artisan schedule:run`
   every minute in cron).
4. Match reported payments with the bank account under Admin, Plan payments.
5. `php artisan blog:check-wording` lists blog posts to edit for the new price.
   Then run `php artisan blog:images` once: it makes full HD and light WebP copies of every article picture and keeps the originals (the scheduler does new ones daily).
