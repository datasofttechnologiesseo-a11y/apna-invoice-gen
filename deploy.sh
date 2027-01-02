#!/bin/bash

# =============================================================================
# Deployment Script — Apna Invoice
# Usage: Run this script ON the server, or via SSH:
#   ssh user@server 'bash /var/www/html/apna-invoice/deploy.sh'
# =============================================================================

set -euo pipefail

# ---- Load values from .env --------------------------------------------------
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ENV_FILE="$SCRIPT_DIR/.env"

if [ ! -f "$ENV_FILE" ]; then
    echo "ERROR: .env file not found at $ENV_FILE" >&2
    exit 1
fi

# Parse key=value pairs from .env (ignores comments and blank lines).
# A missing key gives an empty value; without `|| true` set -e would end the
# script silently before the defaults below could apply.
get_env() {
    grep -E "^$1=" "$ENV_FILE" | head -1 | cut -d '=' -f2- | tr -d '"' | tr -d "'" | tr -d '\r' || true
}

APP_DIR="$(get_env APP_DIR)"
APP_URL="$(get_env APP_URL)"
GIT_BRANCH="$(get_env GIT_BRANCH)"
# -----------------------------------------------------------------------------

# ---- Configuration ----------------------------------------------------------
DEPLOY_DIR="${APP_DIR:-$SCRIPT_DIR}"
BRANCH="${GIT_BRANCH:-main}"
NGINX_SERVICE="nginx"
NGINX_CONF_DIRS="${NGINX_CONF_DIRS:-/etc/nginx/sites-enabled /etc/nginx/conf.d}"
WEB_USER="www-data"
MIN_PHP_VERSION_ID=80200   # keep in step with "php" in composer.json
# -----------------------------------------------------------------------------

# ---- Which PHP serves the website -------------------------------------------
# The command-line `php` can be newer than the PHP-FPM that nginx serves the
# site with. Composer has to run under the website's PHP: run under a newer
# one, an update can install packages the site cannot load, and every page
# shows "Composer detected issues in your platform". Order of preference:
# DEPLOY_PHP_VERSION in .env, the socket in this site's nginx config, the only
# running php-fpm service, then the command-line php.
detect_web_php_version() {
    local found conf_files

    found="$(get_env DEPLOY_PHP_VERSION)"
    if [ -n "$found" ]; then echo "$found"; return; fi

    # shellcheck disable=SC2086
    conf_files="$(grep -rlF "$DEPLOY_DIR" $NGINX_CONF_DIRS 2>/dev/null || true)"
    if [ -n "$conf_files" ]; then
        # shellcheck disable=SC2086
        found="$(grep -hoE 'php[0-9]+\.[0-9]+-fpm' $conf_files 2>/dev/null | grep -oE '[0-9]+\.[0-9]+' | sort -u || true)"
        if [ "$(echo "$found" | wc -w)" -eq 1 ]; then echo "$found"; return; fi
    fi

    found="$(systemctl list-units --type=service --state=running --no-legend 'php*-fpm.service' 2>/dev/null \
        | grep -oE 'php[0-9]+\.[0-9]+-fpm' | grep -oE '[0-9]+\.[0-9]+' | sort -u || true)"
    if [ "$(echo "$found" | wc -w)" -eq 1 ]; then echo "$found"; return; fi

    php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;'
}
# -----------------------------------------------------------------------------

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
CYAN='\033[0;36m'
NC='\033[0m'

log()    { echo -e "${CYAN}[DEPLOY]${NC} $1"; }
success(){ echo -e "${GREEN}[OK]${NC}     $1"; }
warn()   { echo -e "${YELLOW}[WARN]${NC}   $1"; }
error()  { echo -e "${RED}[ERROR]${NC}  $1"; exit 1; }

log "Starting deployment to $DEPLOY_DIR"
START_TIME=$(date +%s)

# ---- Validate directory -----------------------------------------------------
[ -d "$DEPLOY_DIR" ] || error "Deploy directory not found: $DEPLOY_DIR"
cd "$DEPLOY_DIR"

# ---- Use the website's PHP for everything below -----------------------------
WEB_PHP_VERSION="$(detect_web_php_version)"
PHP_BIN="$(command -v "php${WEB_PHP_VERSION}" || command -v php)"
PHP_BIN_VERSION="$("$PHP_BIN" -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
[ "$PHP_BIN_VERSION" = "$WEB_PHP_VERSION" ] \
    || error "The website runs PHP $WEB_PHP_VERSION but there is no php${WEB_PHP_VERSION} command here (found PHP $PHP_BIN_VERSION). Install php${WEB_PHP_VERSION}-cli, or set DEPLOY_PHP_VERSION in .env."
"$PHP_BIN" -r "exit(PHP_VERSION_ID >= $MIN_PHP_VERSION_ID ? 0 : 1);" \
    || error "The website runs PHP $WEB_PHP_VERSION. Apna Invoice needs PHP 8.2 or newer. Switch the site to PHP 8.2+ and deploy again."
PHP_FPM_SERVICE="php${WEB_PHP_VERSION}-fpm"

COMPOSER_BIN="$(command -v composer)" || error "composer not found"
# Run Composer under the website's PHP. A wrapper script (not PHP) is run as is.
run_composer() {
    if head -c 512 "$COMPOSER_BIN" | grep -qE '^#!.*php|<\?php|__HALT_COMPILER'; then
        "$PHP_BIN" "$COMPOSER_BIN" "$@"
    else
        warn "composer is not a PHP file; it may run under a different PHP than the website"
        "$COMPOSER_BIN" "$@"
    fi
}
success "Using PHP $WEB_PHP_VERSION ($PHP_BIN), same as the website"

# ---- Safety net: undo a failed deploy ---------------------------------------
# Users must never be left on a half-deployed site. STAGE says how far we got;
# if any step fails, on_exit puts back the version that was running before:
#   prepare  nothing changed yet, just come back up
#   code     new code is in place, the database untouched or fully
#            migrated: old code back (it runs on either, see "live")
#   migrate  a migration failed part way: database from the backup taken a
#            moment earlier (the site was down, so nobody wrote to it), then
#            old code back. If the restore fails the site STAYS in
#            maintenance mode rather than run on a half-migrated database.
#   live     the new version did not answer after going live: old code back.
#            Migrations only ever add columns and tables, so the old code
#            runs fine on the new schema and data entered since is kept.
STAGE="prepare"
BACKUP_FILE=""
TABLES_BEFORE=""
MYSQL_OPTS_FILE=""

git config --global --add safe.directory "$DEPLOY_DIR"
PREV_COMMIT="$(git rev-parse HEAD)"

DB_CONNECTION="$(get_env DB_CONNECTION)"
DB_DATABASE="$(get_env DB_DATABASE)"

# Client options file (mode 600) so the password never shows in `ps`.
make_mysql_opts_file() {
    if [ -z "$MYSQL_OPTS_FILE" ]; then
        MYSQL_OPTS_FILE="$(mktemp)"
        chmod 600 "$MYSQL_OPTS_FILE"
        {
            echo "[client]"
            [ -n "$(get_env DB_HOST)" ] && echo "host=$(get_env DB_HOST)"
            [ -n "$(get_env DB_PORT)" ] && echo "port=$(get_env DB_PORT)"
            echo "user=$(get_env DB_USERNAME)"
            echo "password=\"$(get_env DB_PASSWORD)\""
        } > "$MYSQL_OPTS_FILE"
    fi
}

backup_database() {
    local dir="storage/app/deploy-backups" stamp
    stamp="$(date +%Y%m%d-%H%M%S)-$(git rev-parse --short "$PREV_COMMIT")"
    mkdir -p "$dir"
    case "$DB_CONNECTION" in
        mysql|mariadb)
            command -v mysqldump >/dev/null || return 1
            make_mysql_opts_file
            TABLES_BEFORE="$(mysql --defaults-extra-file="$MYSQL_OPTS_FILE" -N -e 'SHOW TABLES' "$DB_DATABASE" | tr -d '\r')" || return 1
            BACKUP_FILE="$dir/db-$stamp.sql.gz"
            mysqldump --defaults-extra-file="$MYSQL_OPTS_FILE" --single-transaction --quick \
                --routines --triggers --no-tablespaces "$DB_DATABASE" | gzip > "$BACKUP_FILE" || return 1
            ;;
        sqlite)
            local file="${DB_DATABASE:-database/database.sqlite}"
            BACKUP_FILE="$dir/db-$stamp.sqlite"
            cp "$file" "$BACKUP_FILE" || return 1
            ;;
        *)
            return 1
            ;;
    esac
    # Keep the five most recent.
    ls -1t "$dir"/db-* 2>/dev/null | tail -n +6 | xargs -r rm -f
}

restore_database() {
    [ -n "$BACKUP_FILE" ] && [ -f "$BACKUP_FILE" ] || return 1
    case "$DB_CONNECTION" in
        mysql|mariadb)
            local opts tables_now t drop=""
            opts="$MYSQL_OPTS_FILE"
            # Tables a failed migration created are not in the dump; drop them
            # so the next deploy can create them cleanly.
            tables_now="$(mysql --defaults-extra-file="$opts" -N -e 'SHOW TABLES' "$DB_DATABASE" | tr -d '\r')" || return 1
            for t in $tables_now; do
                echo "$TABLES_BEFORE" | grep -qxF "$t" || drop="$drop\`$t\`,"
            done
            if [ -n "$drop" ]; then
                mysql --defaults-extra-file="$opts" -e "SET FOREIGN_KEY_CHECKS=0; DROP TABLE ${drop%,}; SET FOREIGN_KEY_CHECKS=1;" "$DB_DATABASE" || return 1
            fi
            gunzip -c "$BACKUP_FILE" | mysql --defaults-extra-file="$opts" "$DB_DATABASE" || return 1
            ;;
        sqlite)
            cp "$BACKUP_FILE" "${DB_DATABASE:-database/database.sqlite}" || return 1
            ;;
    esac
}

rollback_code() {
    warn "Putting back the previous version ($(git rev-parse --short "$PREV_COMMIT"))..."
    git reset --hard "$PREV_COMMIT" || return 1
    run_composer install --no-dev --optimize-autoloader --no-interaction --quiet || return 1
    if [ -f "package.json" ]; then
        npm ci --prefer-offline --quiet && npm run build || return 1
    fi
    "$PHP_BIN" artisan optimize:clear --except=cache >/dev/null || return 1
    "$PHP_BIN" artisan optimize >/dev/null || return 1
    sudo systemctl restart "$PHP_FPM_SERVICE" || return 1
}

on_exit() {
    local status=$?
    set +e
    [ "$status" -ne 0 ] && undo_failed_deploy
    # Last, the restore above still needs it.
    [ -n "$MYSQL_OPTS_FILE" ] && rm -f "$MYSQL_OPTS_FILE"
}

undo_failed_deploy() {
    echo ""
    warn "Deploy failed during stage '$STAGE'. Undoing it so users are not affected."
    case "$STAGE" in
        prepare)
            ;;
        code|live)
            rollback_code || { warn "Could not put the previous version back. The site stays in maintenance mode. See DEPLOY.md, 'A deploy failed'."; "$PHP_BIN" artisan down --render="errors::503" >/dev/null 2>&1; return; }
            ;;
        migrate)
            if restore_database && rollback_code; then
                warn "Database restored from $BACKUP_FILE"
            else
                warn "Could not restore the database automatically. The site stays in maintenance mode."
                warn "Backup to restore: $DEPLOY_DIR/$BACKUP_FILE (see DEPLOY.md, 'A deploy failed')."
                return
            fi
            ;;
    esac
    "$PHP_BIN" artisan up >/dev/null 2>&1
    warn "The previous version is live again. Fix the error above and deploy again."
}
trap on_exit EXIT

# Answers 2xx/3xx = healthy, 5xx = broken. No answer at all (000) or a 4xx
# from a firewall means the server can't check itself, which is not the same
# as broken, so that only warns.
health_check() {
    local path code try
    if [ -z "$APP_URL" ] || ! command -v curl >/dev/null; then
        warn "APP_URL or curl missing; open the site and check it by hand"
        return 0
    fi
    for path in /up /login; do
        for try in 1 2 3; do
            code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "${APP_URL%/}$path" || true)"
            case "$code" in
                2*|3*) break ;;
            esac
            sleep 3
        done
        case "$code" in
            2*|3*) success "$path answers $code" ;;
            5*)    warn "$path answers $code"; return 1 ;;
            *)     warn "Could not check $path from this server (got '$code'); open the site and check it by hand" ;;
        esac
    done
}

# ---- Put app in maintenance mode -------------------------------------------
log "Enabling maintenance mode..."
"$PHP_BIN" artisan down --retry=15 --render="errors::503" 2>/dev/null || warn "Maintenance mode not activated (non-fatal)"

# ---- Git pull ----------------------------------------------------------------
log "Fetching latest code from branch: $BRANCH"
git fetch origin
STAGE="code"
git reset --hard "origin/$BRANCH"
git pull origin "$BRANCH"
success "Code updated ($(git rev-parse --short "$PREV_COMMIT") -> $(git rev-parse --short HEAD))"

# ---- Composer ---------------------------------------------------------------
# Always `install` (exact versions from composer.lock), never `update`, on the
# server. This also repairs a vendor folder left behind by a manual update.
log "Installing PHP dependencies (no-dev) from composer.lock..."
run_composer install --no-dev --optimize-autoloader --no-interaction --quiet
"$PHP_BIN" -r 'require "vendor/autoload.php";' >/dev/null 2>&1 \
    || error "The installed packages do not load on PHP $WEB_PHP_VERSION. Check: $PHP_BIN -r 'require \"vendor/autoload.php\";'  (see DEPLOY.md, Troubleshooting)"
success "Composer done, packages load on PHP $WEB_PHP_VERSION"

# ---- Node / Vite build ------------------------------------------------------
if [ -f "package.json" ]; then
    log "Installing Node dependencies..."
    npm ci --prefer-offline --quiet
    log "Building frontend assets (vite)..."
    npm run build
    success "Frontend assets built"
fi

# ---- Laravel optimizations --------------------------------------------------
log "Caching config, routes and views..."
"$PHP_BIN" artisan config:clear
"$PHP_BIN" artisan route:clear
"$PHP_BIN" artisan view:clear
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan view:cache
"$PHP_BIN" artisan optimize
success "Laravel optimized"

# ---- Database backup, then migrations ---------------------------------------
# The site is in maintenance mode, so the backup is exactly what the
# migrations start from. No backup, no migration: set DEPLOY_SKIP_DB_BACKUP=true
# in .env only if you take your own dump right before deploying.
log "Backing up the database before migrating..."
if backup_database; then
    success "Database backed up to $BACKUP_FILE"
elif [ "$(get_env DEPLOY_SKIP_DB_BACKUP)" = "true" ]; then
    warn "Could not back up the database; continuing because DEPLOY_SKIP_DB_BACKUP=true"
else
    error "Could not back up the database ($DB_CONNECTION; is mysqldump installed?). Nothing was migrated. See DEPLOY.md, 'A deploy failed'."
fi

log "Running database migrations..."
STAGE="migrate"
"$PHP_BIN" artisan migrate --force
STAGE="code"
success "Migrations complete"

# ---- Storage link (safe — skips if already linked) --------------------------
"$PHP_BIN" artisan storage:link 2>/dev/null || warn "Storage link already exists or failed (non-fatal)"

# ---- Permissions ------------------------------------------------------------
log "Setting directory permissions..."
sudo chown -R "$WEB_USER:$WEB_USER" storage bootstrap/cache
sudo chmod -R 775 storage bootstrap/cache
success "Permissions set"

# ---- Scheduler ---------------------------------------------------------------
# The nightly database backup, reminders and recurring invoices all need it.
CRON_LINES="$( { sudo crontab -u "$WEB_USER" -l; crontab -l; sudo crontab -l; cat /etc/crontab /etc/cron.d/*; systemctl list-timers --all; } 2>/dev/null | grep -v '^[[:space:]]*#' || true)"
if ! grep -qE 'schedule:(run|work)|laravel-schedule' <<< "$CRON_LINES"; then
    warn "No scheduler found, so nightly backups and reminders will NOT run. Open:  sudo crontab -u $WEB_USER -e"
    warn "and add:  * * * * * cd $DEPLOY_DIR && $PHP_BIN artisan schedule:run >> /dev/null 2>&1"
fi

# ---- Subscriptions -----------------------------------------------------------
# With neither Razorpay nor a UPI ID customers see no Subscribe button and nobody can pay.
if grep -qE '^RAZORPAY_KEY_SECRET=["'"'"']?[^"'"'"'[:space:]]+' .env; then
    if RZP="$($PHP_BIN artisan plan:orders --test 2>&1)"; then
        success "$(tail -n 1 <<< "$RZP")"
    else
        warn "Online payment does NOT work yet: $(tr '\n' ' ' <<< "$RZP")"
        warn "Check the keys in .env, and that this server's address is in the IP whitelist of the Razorpay dashboard."
    fi
elif grep -qE '^BILLING_UPI_ID=["'"'"']?[^"'"'"'[:space:]]+' .env; then
    warn "RAZORPAY_KEY_ID and RAZORPAY_KEY_SECRET are not set in .env, so every payment has to be confirmed by hand."
else
    warn "Neither Razorpay keys nor BILLING_UPI_ID are set in .env, so the Subscribe option is HIDDEN from customers."
    warn "Add them to $DEPLOY_DIR/.env and run:  $PHP_BIN artisan config:cache"
fi

# ---- Restart services -------------------------------------------------------
log "Restarting $PHP_FPM_SERVICE..."
sudo systemctl restart "$PHP_FPM_SERVICE" || error "Failed to restart $PHP_FPM_SERVICE"
success "$PHP_FPM_SERVICE restarted"

log "Reloading $NGINX_SERVICE..."
sudo systemctl reload "$NGINX_SERVICE" || sudo systemctl restart "$NGINX_SERVICE" || error "Failed to restart $NGINX_SERVICE"
success "$NGINX_SERVICE reloaded"

# ---- Bring app back up ------------------------------------------------------
log "Disabling maintenance mode..."
STAGE="live"
"$PHP_BIN" artisan up
success "App is live"

log "Checking the site answers..."
health_check || error "The new version is not answering properly."
STAGE="done"

# Without compression the first visit downloads about four times as much.
CSS_FILE="$(ls public/build/assets/*.css 2>/dev/null | head -1 || true)"
if [ -n "$CSS_FILE" ] && ! curl -skI -m 10 -H 'Accept-Encoding: gzip' "${APP_URL%/}/build/assets/$(basename "$CSS_FILE")" | grep -qi '^content-encoding:'; then
    warn "$NGINX_SERVICE sends the CSS and JS uncompressed, so pages open slower on mobile data."
    warn "To switch compression on (once, checked and undone if nginx refuses it):  sudo bash docs/nginx-speed.sh"
fi

# ---- Done -------------------------------------------------------------------
END_TIME=$(date +%s)
ELAPSED=$((END_TIME - START_TIME))
echo ""
echo -e "${GREEN}=================================================${NC}"
echo -e "${GREEN}  Deployment complete in ${ELAPSED}s${NC}"
echo -e "${GREEN}  Branch : $BRANCH${NC}"
echo -e "${GREEN}  Dir    : $DEPLOY_DIR${NC}"
echo -e "${GREEN}  URL    : $APP_URL${NC}"
echo -e "${GREEN}=================================================${NC}"
