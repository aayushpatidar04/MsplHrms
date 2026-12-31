#!/usr/bin/env bash
# Safe, repeatable deployment. Run from the application folder as the application user.
#   scripts/deploy.sh            upgrade or first install
#   SKIP_BACKUP=1 scripts/deploy.sh   first install, when there is nothing to back up
set -Eeuo pipefail
cd "$(dirname "$0")/.."
step() { printf '\n==> %s\n' "$*"; }
fail() { printf '\nSTOPPED: %s\n' "$*" >&2; exit 1; }
trap 'printf "\nDeployment failed on line %s. The site may be in maintenance mode: fix the cause and run this again, or follow the rollback steps in docs/DEPLOYMENT.md.\n" "$LINENO" >&2' ERR

step "Checking the environment"
[ -f .env ] || fail ".env is missing. Copy .env.example and fill it in."
value() { { grep -E "^$1=" .env || true; } | tail -1 | cut -d= -f2- | sed -E 's/^"(.*)"$/\1/'; }
for k in APP_KEY APP_URL DB_CONNECTION DB_HOST DB_DATABASE DB_USERNAME DB_PASSWORD REDIS_HOST REVERB_APP_ID REVERB_APP_KEY REVERB_APP_SECRET MAIL_HOST; do
    [ -n "$(value $k)" ] || fail "$k is empty in .env"
done
[ "$(value APP_ENV)" = production ] || fail "APP_ENV must be production"
[ "$(value APP_DEBUG)" = false ] || fail "APP_DEBUG must be false"
case "$(value APP_URL)" in https://*) ;; *) fail "APP_URL must start with https://" ;; esac
php -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);' || fail "PHP 8.3 or newer is required"
for e in redis pdo_mysql mbstring intl gd zip pcntl; do php -m | grep -qix "$e" || fail "PHP extension $e is missing"; done
command -v node >/dev/null || fail "Node.js is required to build the web application"

step "Installing PHP packages"
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction

step "Building the web application"
npm ci --no-audit --no-fund
npm run build

php artisan config:clear
php artisan db:show >/dev/null || fail "The database is not reachable"

if [ "${SKIP_BACKUP:-0}" != 1 ]; then
    step "Backing up before migrating"
    bash scripts/backup.sh
fi

step "Updating the database (maintenance mode)"
php artisan down --retry=30 || true
php artisan migrate --force
php artisan db:seed --class=MasterSeeder --force

step "Refreshing caches and background services"
php artisan storage:link 2>/dev/null || true
php artisan optimize
php artisan horizon:terminate
php artisan reverb:restart
php artisan up

step "Checking health"
sleep 3
curl -fsS --max-time 15 "$(value APP_URL)/up" >/dev/null || fail "The site does not answer on /up"
php artisan hrms:health || fail "The application is updated, but a background service is not healthy (see above). On a first installation, start the services now and run: php artisan hrms:health"
step "Deployed"
