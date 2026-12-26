#!/bin/bash
# Deploys the PHP app (run by .cpanel.yml).
# - app/  → ~/circulr-app       shared PHP code and the ERP, outside public_html (the web can't reach it)
# - api/  → ~/public_html/api   the booking endpoint
# - erp/  → ~/public_html/erp   the ERP's one entry file and its styles/scripts
# - quotes/ → ~/public_html/quotes  the quote sheet phone app (its code is the ERP's)
# - ~/circulr-private/erp-setup-code.txt is created once: the one-time code that lets the owner set up the ERP.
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

for d in "$APP" "$WEB/api" "$WEB/erp" "$WEB/quotes"; do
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

if [ ! -e "$PRIV/erp-setup-code.txt" ]; then
  head -c 18 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$PRIV/erp-setup-code.txt"
  chmod 600 "$PRIV/erp-setup-code.txt"
  echo "app: created $PRIV/erp-setup-code.txt (the one-time ERP set-up code)"
fi
mkdir -p "$PRIV/sessions" && chmod 700 "$PRIV/sessions"

mkdir -p "$WEB/erp/assets"
cp erp/index.php erp/.user.ini erp/app.webmanifest erp/sw.js "$WEB/erp/"
cp erp/assets/*.css erp/assets/*.js erp/assets/*.png erp/assets/*.woff2 "$WEB/erp/assets/"
mkdir -p "$WEB/erp/assets/pdfjs"
cp erp/assets/pdfjs/* "$WEB/erp/assets/pdfjs/"
mkdir -p "$WEB/erp/assets/pf"
cp erp/assets/pf/* "$WEB/erp/assets/pf/"
mkdir -p "$WEB/erp/assets/xls"
cp erp/assets/xls/* "$WEB/erp/assets/xls/"
mkdir -p "$WEB/erp/assets/ocr"
cp erp/assets/ocr/* "$WEB/erp/assets/ocr/"
mkdir -p "$WEB/quotes"
cp quotes/index.php quotes/app.webmanifest quotes/*.css quotes/*.png erp/sw.js "$WEB/quotes/"
for pair in "quotes/.htaccess:$WEB/quotes/.htaccess:CIRCULR-QUOTES" "erp/.htaccess:$WEB/erp/.htaccess:CIRCULR-ERP" "erp/assets/.htaccess:$WEB/erp/assets/.htaccess:CIRCULR-ERP-ASSETS"; do
  src=${pair%%:*}; rest=${pair#*:}; dst=${rest%%:*}; tag=${rest#*:}
  if [ -f "$dst" ]; then
    grep -q "$tag" "$dst" || { printf '\n' >> "$dst"; cat "$src" >> "$dst"; }
  else
    cp "$src" "$dst"
  fi
done

# the phone app came later: tell the server what kind of file its description is
grep -q "CIRCULR-APP" "$WEB/erp/.htaccess" || printf '\n# CIRCULR-APP\nAddType application/manifest+json .webmanifest\n' >> "$WEB/erp/.htaccess"

# The website's colour and font. The ERP writes theme.css (Admin, Theme), so it is only made here when missing, never replaced.
mkdir -p "$WEB/site"
[ -e "$WEB/site/theme.css" ] || echo '/* The original look. Change it in the ERP: Admin, Theme. */' > "$WEB/site/theme.css"
grep -qs "CIRCULR-THEME" "$WEB/site/.htaccess" || printf '\n# CIRCULR-THEME: browsers check for a new look on every visit\n<Files "theme.css">\n  <IfModule mod_expires.c>\n    ExpiresActive Off\n  </IfModule>\n  <IfModule mod_headers.c>\n    Header set Cache-Control "no-cache"\n  </IfModule>\n</Files>\n' >> "$WEB/site/.htaccess"

mkdir -p "$WEB/api"
cp api/booking.php api/hit.php api/outreach.php api/contacts.php api/backup.php "$WEB/api/"
if [ -f "$WEB/api/.htaccess" ]; then
  grep -q "CIRCULR-API" "$WEB/api/.htaccess" || { printf '\n' >> "$WEB/api/.htaccess"; cat api/.htaccess >> "$WEB/api/.htaccess"; }
else
  cp api/.htaccess "$WEB/api/.htaccess"
fi
# hit.php came later: open it in an .htaccess that was made before it
grep -q "hit.php" "$WEB/api/.htaccess" || printf '\n# CIRCULR-HITS: visitor counts\n<Files "hit.php">\n  Require all granted\n</Files>\n' >> "$WEB/api/.htaccess"
grep -q "outreach.php" "$WEB/api/.htaccess" || printf '\n# CIRCULR-OUTREACH: the outreach Gmail script\n<Files "outreach.php">\n  Require all granted\n</Files>\n' >> "$WEB/api/.htaccess"
grep -q "contacts.php" "$WEB/api/.htaccess" || printf '\n# CIRCULR-CONTACTS: brand contacts added automatically\n<Files "contacts.php">\n  Require all granted\n</Files>\n' >> "$WEB/api/.htaccess"
grep -q "backup.php" "$WEB/api/.htaccess" || printf '\n# CIRCULR-BACKUP: the nightly backup script\n<Files "backup.php">\n  Require all granted\n</Files>\n' >> "$WEB/api/.htaccess"
echo "app: deployed"
