#!/bin/bash
# Deploys the Sponsorship ERP (run by .cpanel.yml). It shares nothing with the billing ERP.
# - sponsor-app/       → ~/circulr-sponsorships            its code, outside public_html
# - erp-sponsorships/  → ~/public_html/erp-sponsorships    its one entry file and its styles/scripts
# - ~/circulr-private/sponsorships-setup-code.txt is created once: the one-time code for setting it up.
# Everything replaced is backed up to ~/site-backups/<stamp>/ first. Nothing is deleted.
set -u
APP=$HOME/circulr-sponsorships
PRIV=$HOME/circulr-private
WEB=$HOME/public_html/erp-sponsorships
BK=$HOME/site-backups/$(date +%Y%m%d-%H%M%S)-sponsorships
[ -d sponsor-app ] && [ -d erp-sponsorships ] || { echo "sponsorships: no folder, skipping"; exit 0; }

[ -d "$APP" ] && mkdir -p "$BK/app" && cp -R "$APP/." "$BK/app/"
if [ -d "$WEB" ]; then
  mkdir -p "$BK/web/assets"
  cp "$WEB/index.php" "$WEB/.htaccess" "$BK/web/" 2>/dev/null
  cp "$WEB"/assets/*.css "$WEB"/assets/*.js "$BK/web/assets/" 2>/dev/null
fi

mkdir -p "$APP" "$PRIV" && chmod 700 "$APP" "$PRIV"
cp -R sponsor-app/. "$APP/"
for d in sponsorship-files sponsorship-sessions; do mkdir -p "$PRIV/$d" && chmod 700 "$PRIV/$d"; done
if [ ! -e "$PRIV/sponsorships-setup-code.txt" ]; then
  head -c 18 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$PRIV/sponsorships-setup-code.txt"
  chmod 600 "$PRIV/sponsorships-setup-code.txt"
  echo "sponsorships: created $PRIV/sponsorships-setup-code.txt (the one-time set-up code)"
fi

mkdir -p "$WEB/assets/pdfjs" "$WEB/assets/ocr"
cp erp-sponsorships/index.php erp-sponsorships/.user.ini erp-sponsorships/app.webmanifest "$WEB/"
cp erp-sponsorships/assets/* "$WEB/assets/"
# its own copies of the PDF and picture readers (kept once in the repository)
cp erp/assets/pdfjs/* "$WEB/assets/pdfjs/"
cp erp/assets/ocr/* "$WEB/assets/ocr/"
for f in .htaccess assets/.htaccess; do
  if [ ! -f "$WEB/$f" ]; then cp "erp-sponsorships/$f" "$WEB/$f"
  elif ! grep -q "CIRCULR-SPONSORSHIPS" "$WEB/$f"; then printf '\n' >> "$WEB/$f"; cat "erp-sponsorships/$f" >> "$WEB/$f"; fi
done
echo "sponsorships: deployed"
