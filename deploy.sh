#!/usr/bin/env bash
# Update the site on the server with the latest code from GitHub.
# Usage (inside the project folder):   bash deploy.sh
# Different PHP binary (e.g. cPanel):  PHP=/usr/local/bin/php83 bash deploy.sh
set -euo pipefail

cd "$(dirname "$0")"
PHP="${PHP:-php}"
BRANCH="${BRANCH:-main}"

if command -v composer >/dev/null 2>&1; then
  COMPOSER=(composer)
elif [ -f composer.phar ]; then
  COMPOSER=("$PHP" composer.phar)
else
  echo "Composer not found. Install it or put composer.phar in this folder." >&2
  exit 1
fi

step() { printf '\n\033[1;32m==> %s\033[0m\n' "$1"; }

if [ ! -f .env ]; then
  echo ".env is missing. Run: cp .env.example .env && $PHP artisan key:generate, then fill in the database details." >&2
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
  echo "Already up to date. (Run FORCE=1 bash deploy.sh to rebuild caches anyway.)"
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

step "Maintenance mode off"
"$PHP" artisan up
down=0

printf '\n\033[1;32mDone. Now running: %s\033[0m\n' "$(git log -1 --pretty='%h %s')"
