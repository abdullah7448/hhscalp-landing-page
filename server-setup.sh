#!/usr/bin/env bash
# One-time setup of the Laravel site on a CyberPanel (OpenLiteSpeed) server. Run as root.
#   bash server-setup.sh
# What it does:
#   1. Backs up the current public_html (old WordPress) to a .tar.gz, then empties it.
#   2. Makes sure PHP 8.4+ (LiteSpeed lsphp) and Composer are installed.
#   3. Clones the project into public_html and creates the database + .env.
#   4. Imports /root/hhscalp-database.sql if present, otherwise migrates + seeds and creates an admin.
#   5. Points the website's document root to public_html/public and uses PHP 8.4+.
# Later updates: cd /home/DOMAIN/public_html && bash deploy.sh
set -euo pipefail

DOMAIN="${DOMAIN:-hhscalp.com}"
REPO="${REPO:-https://github.com/abdullah7448/hhscalp-landing-page.git}"
SQL_FILE="${SQL_FILE:-/root/hhscalp-database.sql}"
ADMIN_EMAIL="${ADMIN_EMAIL:-admin@$DOMAIN}"

SITE="/home/$DOMAIN"
WEB="$SITE/public_html"
VHOST="/usr/local/lsws/conf/vhosts/$DOMAIN/vhost.conf"
STAMP="$(date +%Y%m%d-%H%M%S)"

step() { printf '\n\033[1;32m==> %s\033[0m\n' "$1"; }
die() { printf '\n\033[1;31mERROR: %s\033[0m\n' "$1" >&2; exit 1; }

[ "$(id -u)" = 0 ] || die "Run as root."
[ -d "$WEB" ] || die "$WEB not found. Create the website $DOMAIN in CyberPanel first."
[ -f "$VHOST" ] || die "$VHOST not found."
OWNER="$(stat -c %U "$WEB")"
GROUP_WEB="$(stat -c %G "$WEB")"
as_owner() { sudo -u "$OWNER" -H "$@"; }

# ---------------------------------------------------------------- PHP 8.4+
step "Checking PHP 8.4+"
find_php() {
  for v in 89 88 87 86 85 84; do
    if [ -x "/usr/local/lsws/lsphp$v/bin/php" ]; then echo "$v"; return; fi
  done
}
PHPV="$(find_php || true)"
if [ -z "$PHPV" ]; then
  echo "Installing lsphp84..."
  apt-get update -y
  apt-get install -y lsphp84 lsphp84-common lsphp84-mysql lsphp84-curl lsphp84-intl lsphp84-opcache || die "Could not install lsphp84."
  PHPV=84
fi
PHP="/usr/local/lsws/lsphp$PHPV/bin/php"
LSPHP="/usr/local/lsws/lsphp$PHPV/bin/lsphp"
"$PHP" -r 'exit(PHP_VERSION_ID >= 80401 ? 0 : 1);' || die "PHP 8.4.1+ required."
echo "Using $("$PHP" -r 'echo PHP_VERSION;') ($PHP)"
# Install missing extensions Laravel needs (package names of the LiteSpeed repo).
missing=()
for ext in pdo_mysql mbstring dom xml curl openssl tokenizer fileinfo ctype session; do
  "$PHP" -m | grep -qi "^$ext$" || missing+=("$ext")
done
if [ "${#missing[@]}" -gt 0 ]; then
  echo "Missing PHP extensions: ${missing[*]} — trying to install"
  apt-get install -y "lsphp$PHPV-common" "lsphp$PHPV-mysql" "lsphp$PHPV-curl" || true
  for ext in "${missing[@]}"; do "$PHP" -m | grep -qi "^$ext$" || die "PHP extension $ext is missing for lsphp$PHPV."; done
fi

# ---------------------------------------------------------------- Composer
step "Checking Composer"
if ! command -v composer >/dev/null 2>&1; then
  cd /tmp
  EXPECTED="$(curl -fsSL https://composer.github.io/installer.sig)"
  curl -fsSL https://getcomposer.org/installer -o composer-setup.php
  ACTUAL="$("$PHP" -r "echo hash_file('sha384', 'composer-setup.php');")"
  [ "$EXPECTED" = "$ACTUAL" ] || { rm -f composer-setup.php; die "Composer installer checksum mismatch."; }
  "$PHP" composer-setup.php --quiet --install-dir=/usr/local/bin --filename=composer
  rm -f composer-setup.php
  cd - >/dev/null
fi
COMPOSER="$(command -v composer)"
command -v git >/dev/null 2>&1 || apt-get install -y git

# ---------------------------------------------------------------- Old site
if [ ! -f "$WEB/artisan" ]; then
  step "Backing up and removing the old site in $WEB"
  if [ -n "$(ls -A "$WEB")" ]; then
    BACKUP="$SITE/backup-public_html-$STAMP.tar.gz"
    tar -czf "$BACKUP" -C "$WEB" .
    chmod 600 "$BACKUP"
    echo "Backup saved: $BACKUP"
    find "$WEB" -mindepth 1 -delete
  fi

  step "Cloning $REPO"
  cd "$SITE"
  as_owner git clone "$REPO" "$WEB"
else
  step "Project already in $WEB — pulling latest code"
  as_owner git -C "$WEB" pull --ff-only
fi
cd "$WEB"

step "Installing PHP packages"
as_owner env COMPOSER_MEMORY_LIMIT=-1 "$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --prefer-dist

# ---------------------------------------------------------------- Database + .env
if [ ! -f .env ]; then
  step "Creating database"
  DB_NAME="hhsc_app"
  DB_USER="hhsc_app"
  DB_PASS="$(openssl rand -base64 30 | tr -dc 'A-Za-z0-9' | head -c 24)"
  ROOTPW=""
  [ -f /etc/cyberpanel/mysqlPassword ] && ROOTPW="$(cat /etc/cyberpanel/mysqlPassword)"
  mysql_root() { if [ -n "$ROOTPW" ]; then mysql -uroot -p"$ROOTPW" "$@"; else mysql -uroot "$@"; fi; }
  # Prefer CyberPanel's CLI so the database shows up in the panel; fall back to plain SQL.
  if command -v cyberpanel >/dev/null 2>&1; then
    cyberpanel createDatabase --databaseWebsite "$DOMAIN" --dbName "$DB_NAME" --dbUsername "$DB_USER" --dbPassword "$DB_PASS" >/dev/null 2>&1 || true
  fi
  if ! mysql -u"$DB_USER" -p"$DB_PASS" -e "USE \`$DB_NAME\`" >/dev/null 2>&1; then
    mysql_root -e "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
      CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
      ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
      GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost'; FLUSH PRIVILEGES;"
  fi
  mysql -u"$DB_USER" -p"$DB_PASS" -e "USE \`$DB_NAME\`" || die "Database login failed."

  step "Writing .env"
  as_owner cp .env.example .env
  setenv() { as_owner sed -i "s|^$1=.*|$1=$2|" .env; grep -q "^$1=" .env || echo "$1=$2" | as_owner tee -a .env >/dev/null; }
  setenv APP_ENV production
  setenv APP_DEBUG false
  setenv APP_URL "https://$DOMAIN"
  setenv LOG_LEVEL error
  setenv DB_HOST 127.0.0.1
  setenv DB_DATABASE "$DB_NAME"
  setenv DB_USERNAME "$DB_USER"
  setenv DB_PASSWORD "$DB_PASS"
  setenv SESSION_SECURE_COOKIE true
  chmod 640 .env
  as_owner "$PHP" artisan key:generate --force

  if [ -f "$SQL_FILE" ]; then
    step "Importing $SQL_FILE"
    mysql -u"$DB_USER" -p"$DB_PASS" "$DB_NAME" < "$SQL_FILE"
    as_owner "$PHP" artisan migrate --force
  else
    step "Creating tables and product"
    as_owner "$PHP" artisan migrate --force
    as_owner "$PHP" artisan db:seed --force
    ADMIN_PASS="$(openssl rand -base64 24 | tr -dc 'A-Za-z0-9' | head -c 16)"
    as_owner "$PHP" artisan admin:create "$ADMIN_EMAIL" --name=Admin --password="$ADMIN_PASS"
    printf 'Admin URL: https://%s/admin\nEmail: %s\nPassword: %s\n' "$DOMAIN" "$ADMIN_EMAIL" "$ADMIN_PASS" > /root/hhscalp-admin.txt
    chmod 600 /root/hhscalp-admin.txt
  fi
else
  step ".env already exists — keeping database settings"
  as_owner "$PHP" artisan migrate --force
fi

# ---------------------------------------------------------------- Permissions
step "Setting permissions"
chown -R "$OWNER:$OWNER" "$WEB"
chown "$OWNER:$GROUP_WEB" "$WEB"
chmod 750 "$WEB"
find "$WEB" -path "$WEB/vendor" -prune -o -type d -exec chmod 755 {} +
chmod -R ug+rwX storage bootstrap/cache public/uploads
chmod +x deploy.sh

# ---------------------------------------------------------------- Web server
step "Pointing $DOMAIN to public_html/public with PHP $PHPV"
cp "$VHOST" "$VHOST.bak-$STAMP"
sed -i -E "s#^(\s*docRoot\s+).*#\1\$VH_ROOT/public_html/public#" "$VHOST"
sed -i -E "s#(/usr/local/lsws|\\\$SERVER_ROOT)/lsphp[0-9]+/bin/lsphp#$LSPHP#g" "$VHOST"
grep -q "autoLoadHtaccess" "$VHOST" || echo "Note: enable 'Auto Load from .htaccess' if pretty URLs fail."
/usr/local/lsws/bin/lswsctrl restart >/dev/null || systemctl restart lsws

step "Caching config"
as_owner "$PHP" artisan optimize:clear >/dev/null
as_owner "$PHP" artisan config:cache
as_owner "$PHP" artisan route:cache
as_owner "$PHP" artisan view:cache

sleep 3
CODE="$(curl -sk -o /dev/null -w '%{http_code}' --resolve "$DOMAIN:443:127.0.0.1" "https://$DOMAIN/" || true)"
step "Done — https://$DOMAIN/ answered HTTP $CODE"
[ -f /root/hhscalp-admin.txt ] && { echo; cat /root/hhscalp-admin.txt; echo "(also saved in /root/hhscalp-admin.txt)"; }
echo
echo "Next: log in to https://$DOMAIN/admin → Settings, enter Meta / Clarity / Bizmation tokens."
echo "Future updates: cd $WEB && bash deploy.sh"
