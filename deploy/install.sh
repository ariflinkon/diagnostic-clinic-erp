#!/bin/sh
# Puts the software on the server, or a new version of it. Run it in the folder of the application:
#   sh deploy/install.sh
# It touches this folder and the web folder only. Other places: WEB=/var/www/html/diagnostic PHP=php COMPOSER_BIN=/usr/bin/composer
set -eu
APP=$(cd "$(dirname "$0")/.." && pwd)
WEB=${WEB:-$(dirname "$APP")/public_html/diagnostic}
PHP=${PHP:-$(ls /opt/alt/php84/usr/bin/php /opt/alt/php83/usr/bin/php 2>/dev/null | head -1)}
PHP=${PHP:-php}
COMPOSER_BIN=${COMPOSER_BIN:-$(command -v composer)}
cd "$APP"

[ -f .env ] || { echo 'There is no .env yet. Run deploy/configure.php first.'; exit 1; }
if [ -e "$WEB" ] && [ ! -f "$WEB/.diagnostic" ]; then
    echo "$WEB belongs to something else. Nothing was done."; exit 1
fi

"$PHP" "$COMPOSER_BIN" install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-progress
# A new version changes tables, so a backup comes first. The very first time there is nothing to keep.
if [ -f "$WEB/.diagnostic" ]; then "$PHP" artisan clinic:backup; fi
"$PHP" artisan down --retry=15 || true
trap '"$PHP" artisan up' EXIT
"$PHP" artisan migrate --force
# Not optimize:clear: it would empty the cache too, where the blocked links and the running limits are.
for part in clear-compiled event:clear config:clear route:clear view:clear; do "$PHP" artisan "$part" -q; done
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache

mkdir -p "$WEB"
touch "$WEB/.diagnostic"
# Build files of the version before stay for a month, for desks that are still open.
for part in build fonts brand-fonts learn connector; do [ -d "public/$part" ] && cp -R "public/$part" "$WEB/"; done
cp public/mark.svg public/manifest.json public/sw.js public/robots.txt public/favicon.ico "$WEB/"
cp deploy/public/.htaccess "$WEB/"
# A second one beside it, such as the open demonstration, has another folder.
sed "s#/diagnostic-app'#/$(basename "$APP")'#" deploy/public/index.php > "$WEB/index.php"
find "$WEB/build" -type f -mtime +30 -exec sh -c 'for f; do [ -f "public/build/${f#"$0"/build/}" ] || rm -f "$f"; done' "$WEB" {} +
chmod 600 .env
"$PHP" artisan clinic:check || true
echo "Installed $(git rev-parse --short HEAD 2>/dev/null || echo '')"
