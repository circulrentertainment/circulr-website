#!/bin/bash
# Deploys the PHP app (run by .cpanel.yml).
# - app/  → ~/circulr-app       shared PHP code, outside public_html (the web can't reach it)
# - api/  → ~/public_html/api   the small public entry files
# - ~/circulr-private/config.php is created once from app/config.example.php and then
#   never overwritten: it holds the database password, so it is not in GitHub.
# Everything replaced is backed up to ~/site-backups/<stamp>/ first. Nothing is deleted.
set -u
APP=$HOME/circulr-app
PRIV=$HOME/circulr-private
WEB=$HOME/public_html
STAMP=$(date +%Y%m%d-%H%M%S)
BK=$HOME/site-backups/$STAMP

[ -d app ] && [ -d api ] || { echo "app: no app/ or api/ folder, skipping"; exit 0; }

for d in "$APP" "$WEB/api"; do
  if [ -d "$d" ] && [ -n "$(ls -A "$d" 2>/dev/null)" ]; then
    mkdir -p "$BK/$(basename "$d")" && cp -R "$d/." "$BK/$(basename "$d")/"
  fi
done

mkdir -p "$APP" && chmod 700 "$APP"
cp -R app/. "$APP/"

mkdir -p "$PRIV" && chmod 700 "$PRIV"
if [ ! -s "$PRIV/config.php" ]; then
  SALT=$(head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n')
  sed -e "s/'salt' => ''/'salt' => '$SALT'/" \
      -e "s#'sheet_url' => ''#'sheet_url' => 'https://script.google.com/macros/s/AKfycbw1rDtmOsSKFSZ7FLi1X12IGVaQzyMwnr9A9o8rdPVS4rItKx-ehe2NVkifVrQAbe4nnw/exec'#" \
      -e "s/'notify' => '',/'notify' => 'circulrentertainment@gmail.com',/" \
      -e "s/'from'   => '',/'from'   => 'noreply@circulrentertainment.com',/" \
      app/config.example.php > "$PRIV/config.php"
  chmod 600 "$PRIV/config.php"
  echo "app: created $PRIV/config.php (add the database details in File Manager)"
fi

mkdir -p "$WEB/api"
cp api/booking.php "$WEB/api/"
if [ -f "$WEB/api/.htaccess" ]; then
  grep -q "CIRCULR-API" "$WEB/api/.htaccess" || { printf '\n' >> "$WEB/api/.htaccess"; cat api/.htaccess >> "$WEB/api/.htaccess"; }
else
  cp api/.htaccess "$WEB/api/.htaccess"
fi
echo "app: deployed"
