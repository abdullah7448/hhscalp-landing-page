#!/usr/bin/env bash
# Brings the latest code from GitHub into this folder and runs the needed commands.
# First run in an empty folder: downloads the project. Every later run: updates it.
#   bash deploy.sh            (as root or the site user)
#   FORCE=1 bash deploy.sh    (rebuild caches even if there is no new code)
# Never touched: .env, public/uploads, storage (not in git).
set -euo pipefail

REPO="https://github.com/abdullah7448/hhscalp-landing-page.git"
BRANCH="main"

cd "$(dirname "$(readlink -f "$0")")"
SELF="$(readlink -f "$0")"

# Run as the folder's owner (CyberPanel site user), not root, so the web server can use the files.
OWNER="$(stat -c %U .)"
if [ "$(id -u)" = 0 ] && [ "$OWNER" != root ]; then
  exec sudo -u "$OWNER" -H env FORCE="${FORCE:-0}" PHP="${PHP:-}" bash "$SELF" "$@"
fi

step() { printf '\n\033[1;32m==> %s\033[0m\n' "$1"; }
die() { printf '\n\033[1;31m%s\033[0m\n' "$1" >&2; exit 1; }

# PHP 8.4+: newest LiteSpeed PHP (CyberPanel) or "php".
if [ -z "${PHP:-}" ]; then
  PHP=php
  for v in 89 88 87 86 85 84; do
    if [ -x "/usr/local/lsws/lsphp$v/bin/php" ]; then PHP="/usr/local/lsws/lsphp$v/bin/php"; break; fi
  done
fi
"$PHP" -r 'exit(PHP_VERSION_ID >= 80401 ? 0 : 1);' 2>/dev/null || die "PHP 8.4.1+ is required. Install lsphp84 first."
command -v composer >/dev/null 2>&1 || die "Composer is not installed."
command -v git >/dev/null 2>&1 || die "git is not installed."
COMPOSER=("$PHP" "$(command -v composer)")
export COMPOSER_MEMORY_LIMIT=-1

installed=0
[ -f .env ] && [ -f vendor/autoload.php ] && installed=1

down=0
finish() { if [ "$down" = 1 ]; then "$PHP" artisan up >/dev/null 2>&1 || true; fi; }
trap finish EXIT

# ---- code
if [ ! -d .git ]; then
  step "First run: downloading the project from GitHub"
  git init -q
  git remote add origin "$REPO"
  git fetch -q origin "$BRANCH"
  git checkout -q -f -B "$BRANCH" "origin/$BRANCH"
else
  step "Checking GitHub for new code"
  git fetch -q origin "$BRANCH"
  if [ "$(git rev-parse HEAD)" = "$(git rev-parse "origin/$BRANCH")" ] && [ "${FORCE:-0}" != 1 ] && [ "$installed" = 1 ]; then
    echo "Already up to date. (FORCE=1 bash deploy.sh rebuilds caches anyway.)"
    exit 0
  fi
  if [ "$installed" = 1 ]; then
    step "Maintenance mode on"
    "$PHP" artisan down --retry=15 || true
    down=1
  fi
  step "Updating code"
  git reset -q --hard "origin/$BRANCH"   # server copy always equals GitHub
fi

# ---- packages
step "Installing PHP packages"
"${COMPOSER[@]}" install --no-dev --optimize-autoloader --no-interaction --prefer-dist

mkdir -p public/uploads/products storage/framework/{cache,sessions,views} storage/logs bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache public/uploads 2>/dev/null || true

if [ ! -f .env ]; then
  die "Code is ready. Now upload .env to $(pwd) and run: bash deploy.sh"
fi
if ! grep -q '^APP_KEY=base64:' .env; then
  step "Generating APP_KEY"
  "$PHP" artisan key:generate --force
fi

# ---- database + caches
step "Database migrations (existing data is kept)"
"$PHP" artisan migrate --force

step "Rebuilding caches"
"$PHP" artisan optimize:clear
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache

step "Reloading PHP (clears opcache)"
pkill -u "$(id -un)" -x lsphp 2>/dev/null || true

if [ "$down" = 1 ]; then
  step "Maintenance mode off"
  "$PHP" artisan up
  down=0
fi

printf '\n\033[1;32mDone. Running: %s\033[0m\n' "$(git log -1 --pretty='%h %s')"
