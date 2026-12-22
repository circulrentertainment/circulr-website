#!/bin/bash
# Deploys hangout-club/ to ~/public_html/the-hangout-club (run by .cpanel.yml).
# - Backs up the live folder first (to ~/site-backups/<stamp>/the-hangout-club).
# - Keeps the Apps Script URL, shared secret and admin password hash out of the
#   public repo: on first run they are copied from the live config.php into
#   ~/thc-private/secrets.php, which config.php loads.
# - Never touches data/registrations.json, data/error.log or other data files.
# - Adds the privacy rules to any existing .htaccess instead of replacing it.
SRC=hangout-club
DEST=$HOME/public_html/the-hangout-club
PRIV=$HOME/thc-private
STAMP=$(date +%Y%m%d-%H%M%S)

[ -d "$SRC" ] || { echo "hangout: no $SRC folder, skipping"; exit 0; }
mkdir -p "$DEST/data"

if [ -d "$DEST" ] && [ -n "$(ls -A "$DEST" 2>/dev/null)" ]; then
  mkdir -p "$HOME/site-backups/$STAMP/the-hangout-club"
  cp -R "$DEST/." "$HOME/site-backups/$STAMP/the-hangout-club/"
fi

mkdir -p "$PRIV" && chmod 700 "$PRIV"
if [ ! -s "$PRIV/secrets.php" ] && [ -f "$DEST/config.php" ]; then
  { echo '<?php'; grep -E "^define\('(GOOGLE_APPS_SCRIPT_URL|SHARED_SECRET|ADMIN_PASSWORD_HASH)'" "$DEST/config.php"; } > "$PRIV/secrets.php"
  chmod 600 "$PRIV/secrets.php"
fi
if [ "$(grep -cE "^define\('(GOOGLE_APPS_SCRIPT_URL|SHARED_SECRET|ADMIN_PASSWORD_HASH)'" "$PRIV/secrets.php" 2>/dev/null)" != "3" ]; then
  echo "hangout: $PRIV/secrets.php is missing or incomplete; leaving the live site unchanged"
  exit 0
fi

# Code and images (not dotfiles, not data/)
for f in "$SRC"/*; do
  [ "$(basename "$f")" = "data" ] && continue
  cp -R "$f" "$DEST/"
done

# .htaccess files: add our rules once, keep anything already there
merge_htaccess() {
  if [ -f "$2" ]; then
    grep -q "THC-PRIVACY" "$2" || { printf '\n' >> "$2"; cat "$1" >> "$2"; }
  else
    cp "$1" "$2"
  fi
}
merge_htaccess "$SRC/.htaccess" "$DEST/.htaccess"
merge_htaccess "$SRC/data/.htaccess" "$DEST/data/.htaccess"
echo "hangout: deployed"
