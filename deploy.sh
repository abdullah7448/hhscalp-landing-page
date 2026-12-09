#!/usr/bin/env bash
# Update the site on the server with the latest code from GitHub.
# Usage (inside the project folder, as root or the site user):   bash deploy.sh
# Rebuild caches even when there is no new code:                 FORCE=1 bash deploy.sh
set -euo pipefail

cd "$(dirname "$(readlink -f "$0")")"
BRANCH="${BRANCH:-main}"

# Run as the owner of the project folder (CyberPanel's site user), never as root,
# so file ownership stays correct for the web server.
OWNER="$(stat -c %U .)"
if [ "$(id -u)" = 0 ] && [ "$OWNER" != root ]; then
  exec sudo -u "$OWNER" -H env FORCE="${FORCE:-0}" BRANCH="$BRANCH" PHP="${PHP:-}" bash "$(readlink -f "$0")" "$@"
fi

# PHP 8.4+ is required. Prefer the newest LiteSpeed PHP (CyberPanel), else "php".
if [ -z "${PHP:-}" ]; then
  PHP=php
  for v in 89 88 87 86 85 84; do
    if [ -x "/usr/local/lsws/lsphp$v/bin/php" ]; then PHP="/usr/local/lsws/lsphp$v/bin/php"; break; fi
  done
fi
"$PHP" -r 'exit(PHP_VERSION_ID >= 80401 ? 0 : 1);' || { echo "PHP 8.4.1+ is required ($("$PHP" -r 'echo PHP_VERSION;') found)." >&2; exit 1; }

if command -v composer >/dev/null 2>&1; then
  COMPOSER=("$PHP" "$(command -v composer)")
elif [ -f composer.phar ]; then
  COMPOSER=("$PHP" composer.phar)
else
  echo "Composer not found." >&2
  exit 1
fi
export COMPOSER_MEMORY_LIMIT=-1

step() { printf '\n\033[1;32m==> %s\033[0m\n' "$1"; }

if [ ! -f .env ]; then
  echo ".env is missing. Run the first-time server setup first." >&2
  exit 1
fi

# If anything fails after this point, bring the site back up.
down=0
finish() {
  if [ "$down" = 1 ]; then
    "$PHP" artisan up >/dev/null 2>&1 || true
  fi
}
trap finish EXIT

step "Fetching latest code ($BRANCH)"
git fetch origin "$BRANCH"
if [ "$(git rev-parse HEAD)" = "$(git rev-parse "origin/$BRANCH")" ] && [ "${FORCE:-0}" != 1 ]; then
  echo "Already up to date. (FORCE=1 bash deploy.sh rebuilds caches anyway.)"
  exit 0
fi

step "Maintenance mode on"
"$PHP" artisan down --retry=15 || true
down=1

step "Updating code"
# Fails safely (nothing is overwritten) if files were edited on the server.
git pull --ff-only origin "$BRANCH"

step "Installing PHP packages"
"${COMPOSER[@]}" install --no-dev --optimize-autoloader --no-interaction --prefer-dist

step "Database migrations (keeps existing data)"
"$PHP" artisan migrate --force

step "Rebuilding caches"
"$PHP" artisan optimize:clear
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache

step "Folder permissions"
mkdir -p public/uploads/products storage/framework/{cache,sessions,views} storage/logs bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache public/uploads 2>/dev/null || true

step "Reloading PHP (clears opcache)"
pkill -u "$(id -un)" -x lsphp 2>/dev/null || true

step "Maintenance mode off"
"$PHP" artisan up
down=0

printf '\n\033[1;32mDone. Now running: %s\033[0m\n' "$(git log -1 --pretty='%h %s')"
