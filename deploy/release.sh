#!/usr/bin/env bash
# Runs on the cPanel server for every full deploy (called by .github/workflows/deploy.yml after the new release
# was unpacked into <app>/.incoming). On the first deploy it also sets the server up with cPanel's own "uapi":
# subdomain, MySQL database + user, .env, roles/brand/categories, admin account, cron job, website PHP and
# document root. Nothing secret is printed: deploy logs may be public.
#
# Usage: release.sh <app folder, relative to home or absolute> <php binary> <domain>
set -euo pipefail

APP="$1"; PHP="$2"; DOMAIN="$3"
ADMIN_EMAIL="coderxboy@gmail.com"; ADMIN_NAME="MASTAAN"; ADMIN_TELEGRAM="mastaankhan"
cd "$HOME"
cd "$APP"
APP_DIR="$(pwd -P)"
PHP_BIN="$(command -v "$PHP")"
HAS_UAPI=no; command -v uapi >/dev/null 2>&1 && HAS_UAPI=yes

uapi_data() {
    "$PHP_BIN" -r '
        $d = json_decode(stream_get_contents(STDIN), true);
        $r = $d["result"] ?? [];
        if (empty($r["status"])) { fwrite(STDERR, "uapi: ".implode("; ", (array) ($r["errors"] ?? ["failed"]))."\n"); exit(1); }
        $v = $r["data"] ?? null;
        foreach (array_slice($argv, 1) as $k) { $v = is_array($v) ? ($v[$k] ?? null) : null; }
        echo is_array($v) ? json_encode($v) : (string) $v;
    ' -- "$@"
}

# ---------- 1. Swap in the new release ----------
if [ -f artisan ] && [ -f .env ]; then "$PHP_BIN" artisan down --retry=15 || true; fi
if [ -d public/.well-known ] && [ ! -e .incoming/public/.well-known ]; then mv public/.well-known .incoming/public/.well-known; fi
for item in $(ls -A .incoming); do
    rm -rf "./$item"
    mv ".incoming/$item" "./$item"
done
rmdir .incoming
mkdir -p storage/app/public storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

# ---------- 2. First deploy: database and .env ----------
FIRST_DEPLOY=no
if [ ! -f .env ]; then
    FIRST_DEPLOY=yes
    [ "$HAS_UAPI" = yes ] || { echo "::error::No .env on the server and cPanel's uapi is not available to create the database. Create .env by hand (see DEPLOYMENT.md)."; exit 1; }
    echo "First deploy: creating the MySQL database with cPanel..."
    PREFIX="$(uapi --output=json Mysql get_restrictions | uapi_data prefix)"
    DB_NAME="${PREFIX}automation"
    DB_USER="${PREFIX}automation"
    DB_PASS="$("$PHP_BIN" -r 'echo bin2hex(random_bytes(16));')Ma7"
    if uapi --output=json Mysql list_databases | uapi_data | grep -q "\"database\":\"${DB_NAME}\""; then
        echo "Database ${DB_NAME} already exists; reusing it."
    else
        uapi --output=json Mysql create_database name="$DB_NAME" | uapi_data >/dev/null
        echo "Created database ${DB_NAME}."
    fi
    if uapi --output=json Mysql list_users | uapi_data | grep -q "\"user\":\"${DB_USER}\""; then
        uapi --output=json Mysql set_password user="$DB_USER" password="$DB_PASS" | uapi_data >/dev/null
        echo "Database user ${DB_USER} already existed; gave it a new password."
    else
        uapi --output=json Mysql create_user name="$DB_USER" password="$DB_PASS" | uapi_data >/dev/null
        echo "Created database user ${DB_USER}."
    fi
    uapi --output=json Mysql set_privileges_on_database user="$DB_USER" database="$DB_NAME" privileges="ALL PRIVILEGES" | uapi_data >/dev/null
    umask 077
    D_DB_NAME="$DB_NAME" D_DB_USER="$DB_USER" D_DB_PASS="$DB_PASS" D_SITE="https://${DOMAIN}" \
        "$PHP_BIN" deploy/make-env.php .env.example > .env.new
    mv .env.new .env
    chmod 600 .env
    umask 022
    unset DB_PASS
    echo "Created .env (production, MySQL, new APP_KEY)."
fi

set_env() {
    if grep -qE "^$1=" .env; then sed -i "s|^$1=.*|$1=$2|" .env; else printf '%s=%s\n' "$1" "$2" >> .env; fi
}
if ! grep -qE '^MAIL_MAILER=(sendmail|smtp)$' .env; then
    set_env MAIL_MAILER sendmail
    set_env MAIL_FROM_ADDRESS "no-reply@${DOMAIN}"
    set_env MAIL_FROM_NAME '"Mind Studio"'
fi

# ---------- 3. Database, seed data, content ----------
grep -qE '^APP_KEY=.+' .env || "$PHP_BIN" artisan key:generate --force
"$PHP_BIN" artisan down --retry=15 || true
"$PHP_BIN" artisan migrate --force
"$PHP_BIN" artisan db:seed --force          # idempotent: roles, languages, brand, 60 categories, default settings
[ -L public/storage ] || "$PHP_BIN" artisan storage:link
"$PHP_BIN" artisan optimize:clear
"$PHP_BIN" artisan optimize
"$PHP_BIN" artisan content:import || echo "::warning::Some content lines failed to import; see Admin → Imports."
"$PHP_BIN" artisan content:schedule || echo "::warning::Scheduling failed; see storage/logs."

# ---------- 4. Admin account (created once, when no super administrator exists) ----------
ADMIN_PASS="$("$PHP_BIN" -r 'echo substr(strtr(base64_encode(random_bytes(18)), "+/", "xy"), 0, 20);')"
if "$PHP_BIN" artisan app:admin "$ADMIN_EMAIL" --name="$ADMIN_NAME" --telegram="$ADMIN_TELEGRAM" --password="$ADMIN_PASS" --only-if-none | grep -q 'is ready'; then
    umask 077
    printf 'Mind Studio admin login\n\nURL:      https://%s/admin\nEmail:    %s\nPassword: %s\n\nChange the password and turn on two-factor authentication after logging in, then delete this file.\n' \
        "$DOMAIN" "$ADMIN_EMAIL" "$ADMIN_PASS" > "$HOME/automation-admin-login.txt"
    umask 022
    echo "Created the admin account ${ADMIN_EMAIL}; its password is in ~/automation-admin-login.txt (readable only by the cPanel user)."
fi
unset ADMIN_PASS

# ---------- 5. Cron job (scheduler + bounded queue worker) ----------
CRON_LINE="* * * * * cd ${APP_DIR} && ${PHP_BIN} artisan schedule:run >> /dev/null 2>&1"
if command -v crontab >/dev/null 2>&1; then
    CURRENT="$(crontab -l 2>/dev/null || true)"
    if ! printf '%s\n' "$CURRENT" | grep -qF "$CRON_LINE"; then
        { printf '%s\n' "$CURRENT" | grep -v "${APP_DIR} && .* artisan schedule:run" | sed '/^$/d'; echo "$CRON_LINE"; } | crontab -
        echo "Cron job added: every minute, php artisan schedule:run."
    fi
else
    echo "::warning::crontab is not available. Add this cron job in cPanel → Cron Jobs: ${CRON_LINE}"
fi

# ---------- 6. The subdomain: create it, website PHP, document root ----------
if [ "$HAS_UAPI" = yes ]; then
    DOCROOT="$(uapi --output=json DomainInfo single_domain_data domain="$DOMAIN" 2>/dev/null | uapi_data documentroot 2>/dev/null || true)"
    if [ -z "$DOCROOT" ]; then
        SUB="${DOMAIN%%.*}"; ROOT="${DOMAIN#*.}"
        if uapi --output=json SubDomain addsubdomain domain="$SUB" rootdomain="$ROOT" dir="${APP_DIR}/public" | uapi_data >/dev/null 2>&1; then
            echo "Created the subdomain ${DOMAIN} → ${APP_DIR}/public. Run AutoSSL in cPanel → SSL/TLS Status if https does not work in a few minutes."
            DOCROOT="${APP_DIR}/public"
        else
            echo "::warning::Could not create ${DOMAIN} (is ${ROOT} on this cPanel account?). Add it in cPanel → Domains with document root ${APP_DIR}/public."
        fi
    fi
    if [ -n "$DOCROOT" ]; then
        CURRENT_PHP="$(uapi --output=json LangPHP php_get_vhost_versions | "$PHP_BIN" -r '
            $d = json_decode(stream_get_contents(STDIN), true);
            foreach ($d["result"]["data"] ?? [] as $v) { if (($v["vhost"] ?? "") === $argv[1]) { echo $v["version"] ?? ""; } }
        ' -- "$DOMAIN" || true)"
        if [ -n "$CURRENT_PHP" ] && ! printf '%s' "$CURRENT_PHP" | grep -qE 'php8[3-9]$'; then
            BEST="$(uapi --output=json LangPHP php_get_installed_versions | "$PHP_BIN" -r '
                $d = json_decode(stream_get_contents(STDIN), true);
                $vs = array_filter($d["result"]["data"]["versions"] ?? [], fn ($v) => preg_match("/^ea-php(8[3-9])$/", $v));
                rsort($vs); echo $vs[0] ?? "";
            ' || true)"
            if [ -n "$BEST" ]; then
                uapi --output=json LangPHP php_set_vhost_versions vhost="$DOMAIN" version="$BEST" | uapi_data >/dev/null \
                    && echo "Website PHP for ${DOMAIN}: ${CURRENT_PHP} → ${BEST}." \
                    || echo "::warning::Could not switch the website PHP. In cPanel → MultiPHP Manager choose PHP 8.3+ for ${DOMAIN}."
            fi
        fi
        if [ "$(readlink -f "$DOCROOT" 2>/dev/null || true)" = "${APP_DIR}/public" ]; then
            echo "${DOMAIN} serves ${APP_DIR}/public."
        else
            if [ -L "$DOCROOT" ]; then
                rm "$DOCROOT"
            elif [ -e "$DOCROOT" ]; then
                BACKUP="${DOCROOT}.before-automation-$(date +%Y%m%d-%H%M%S)"
                mv "$DOCROOT" "$BACKUP"
                echo "Moved the old contents of ${DOCROOT} to ${BACKUP}."
                if [ -d "$BACKUP/.well-known" ] && [ ! -e public/.well-known ]; then cp -a "$BACKUP/.well-known" public/.well-known; fi
            fi
            ln -s "${APP_DIR}/public" "$DOCROOT"
            echo "${DOMAIN} now serves ${APP_DIR}/public (${DOCROOT} → ${APP_DIR}/public)."
        fi
    fi
fi

"$PHP_BIN" artisan up
echo "Deployed $(date -u +%FT%TZ) into ${APP_DIR}."
