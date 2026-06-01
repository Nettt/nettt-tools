#!/bin/bash

# Usage: ./change_domain.sh oud-domein.nl nieuw-domein.nl
# Voorbeeld:
# ./change_domain.sh bestboats.n3ttt.nl bestboats.nl

set -euo pipefail

if [ "$EUID" -ne 0 ]; then
  echo "Dit script moet als root worden uitgevoerd."
  echo "Gebruik: sudo $0 oud-domein.nl nieuw-domein.nl"
  exit 1
fi

OLD_DOMAIN="$1"
NEW_DOMAIN="$2"

if [ -z "$OLD_DOMAIN" ] || [ -z "$NEW_DOMAIN" ]; then
  echo "Gebruik: $0 oud-domein.nl nieuw-domein.nl"
  exit 1
fi

OLD_SITE_DIR="$OLD_DOMAIN"
NEW_SITE_DIR="$NEW_DOMAIN"

OLD_NGINX_CONF="/etc/nginx/conf.d/$OLD_DOMAIN.conf"
NEW_NGINX_CONF="/etc/nginx/conf.d/$NEW_DOMAIN.conf"

OLD_PHPFPM_CONF="/etc/php-fpm.d/$OLD_DOMAIN.conf"
NEW_PHPFPM_CONF="/etc/php-fpm.d/$NEW_DOMAIN.conf"

OLD_SITE_PATH="/srv/www/sites/$OLD_SITE_DIR"
NEW_SITE_PATH="/srv/www/sites/$NEW_SITE_DIR"

DOMAINS_FILE="/etc/dehydrated/domains.txt"

build_server_name() {
  local domain="$1"

  if [[ "$domain" == www.* ]]; then
    local no_www="${domain#www.}"
    echo "$domain $no_www"
  else
    echo "$domain www.$domain"
  fi
}

build_dehydrated_entry() {
  local domain="$1"

  if [[ "$domain" == www.* ]]; then
    local no_www="${domain#www.}"
    echo "$domain $no_www"
  else
    echo "$domain www.$domain"
  fi
}

NEW_SERVER_NAME="$(build_server_name "$NEW_DOMAIN")"
NEW_DEHYDRATED_ENTRY="$(build_dehydrated_entry "$NEW_DOMAIN")"

echo "### DOMEIN WIJZIGEN ###"
echo "Van: $OLD_DOMAIN"
echo "Naar: $NEW_DOMAIN"

# Checks — idempotent: sta hervatten toe wanneer een eerdere run de
# verplaatsing al (deels) deed maar later strandde. De verplaatsingen en
# config-bewerkingen hieronder slaan zichzelf over als ze al gebeurd zijn.
if [ ! -d "$OLD_SITE_PATH" ] && [ ! -d "$NEW_SITE_PATH" ]; then
  echo "Geen site map gevonden: noch $OLD_SITE_PATH noch $NEW_SITE_PATH"
  exit 1
fi
if [ -d "$OLD_SITE_PATH" ] && [ -e "$NEW_SITE_PATH" ]; then
  echo "Zowel oude als nieuwe site map bestaan al: $OLD_SITE_PATH en $NEW_SITE_PATH"
  exit 1
fi

echo "# SITE MAP VERPLAATSEN"
if [ -d "$OLD_SITE_PATH" ]; then
  mv "$OLD_SITE_PATH" "$NEW_SITE_PATH"
else
  echo "Al verplaatst (resume): $NEW_SITE_PATH"
fi

echo "# SYMLINKS BIJWERKEN"
while IFS= read -r -d '' link; do
  target="$(readlink "$link")"
  if [[ "$target" == "$OLD_SITE_PATH"* ]]; then
    new_target="${target/#$OLD_SITE_PATH/$NEW_SITE_PATH}"
    ln -sfn "$new_target" "$link"
    echo "Symlink bijgewerkt: $link -> $new_target"
  fi
done < <(find "$NEW_SITE_PATH" -type l -print0)

echo "# NGINX CONFIG"
if [ -f "$OLD_NGINX_CONF" ]; then
  mv "$OLD_NGINX_CONF" "$NEW_NGINX_CONF"
fi
if [ ! -f "$NEW_NGINX_CONF" ]; then
  echo "FOUT: nginx config ontbreekt: $NEW_NGINX_CONF"
  exit 1
fi
sed -i "s|server_name .*;|server_name $NEW_SERVER_NAME;|g" "$NEW_NGINX_CONF"
sed -i "s|/srv/www/sites/$OLD_SITE_DIR/public|/srv/www/sites/$NEW_SITE_DIR/public|g" "$NEW_NGINX_CONF"
sed -i "s|/etc/dehydrated/certs/$OLD_DOMAIN/|/etc/dehydrated/certs/$NEW_DOMAIN/|g" "$NEW_NGINX_CONF"

echo "# PHP-FPM CONFIG"
if [ -f "$OLD_PHPFPM_CONF" ]; then
  mv "$OLD_PHPFPM_CONF" "$NEW_PHPFPM_CONF"
fi
if [ ! -f "$NEW_PHPFPM_CONF" ]; then
  echo "FOUT: PHP-FPM config ontbreekt: $NEW_PHPFPM_CONF"
  exit 1
fi
sed -i "s|/srv/www/sites/$OLD_SITE_DIR|/srv/www/sites/$NEW_SITE_DIR|g" "$NEW_PHPFPM_CONF"

echo "# DEHYDRATED DOMAINS"
if [ -f "$DOMAINS_FILE" ]; then
  TMP_DOMAINS="$(mktemp)"
  grep -v -E "^${OLD_DOMAIN}( |$)|^www\.${OLD_DOMAIN}( |$)" "$DOMAINS_FILE" > "$TMP_DOMAINS" || true

  if ! grep -Fxq "$NEW_DEHYDRATED_ENTRY" "$TMP_DOMAINS"; then
    echo "$NEW_DEHYDRATED_ENTRY" >> "$TMP_DOMAINS"
  fi

  mv "$TMP_DOMAINS" "$DOMAINS_FILE"
else
  echo "Waarschuwing: $DOMAINS_FILE bestaat niet"
fi

echo "# CRONJOB"
OLD_CRON_PATH="/srv/www/sites/$OLD_SITE_DIR/current"
NEW_CRON_PATH="/srv/www/sites/$NEW_SITE_DIR/current"
CRON_USER="nettt"

if ! id "$CRON_USER" >/dev/null 2>&1; then
  echo "FOUT: systeem-user '$CRON_USER' bestaat niet — cron kan niet veilig worden bijgewerkt."
  exit 1
fi

# Cron moet draaien als dezelfde user als PHP-FPM (nettt), anders krijg je
# Permission denied bij file_put_contents op storage/ — web en cron schrijven
# dan om de beurt met verschillende eigenaars.
# Geen tempfile: mktemp draait hier als root (0600) en daarna kan
# `sudo -u $CRON_USER crontab <file>` dat bestand niet lezen → Permission denied.
# Pipe de nieuwe crontab daarom rechtstreeks via stdin in.
sudo -u "$CRON_USER" crontab -l 2>/dev/null \
  | sed "s|$OLD_CRON_PATH|$NEW_CRON_PATH|g" \
  | sudo -u "$CRON_USER" crontab -

if crontab -l 2>/dev/null | grep -F "$NEW_CRON_PATH && php artisan schedule:run" > /dev/null; then
  echo "LET OP: cron voor $NEW_DOMAIN staat óók in de root-crontab — handmatig verwijderen om dubbele runs (en root-owned cachebestanden) te voorkomen."
fi

echo "# CERTIFICATEN"
if ! dehydrated -c --domain "$NEW_DEHYDRATED_ENTRY"; then
  echo "FOUT: dehydrated kon geen certificaat uitgeven voor $NEW_DOMAIN."
  exit 1
fi

echo "# CONFIG TEST"
nginx -t
php-fpm -t

echo "# RELOAD"
systemctl reload php-fpm
systemctl reload nginx

echo "KLAAR!"
echo "Nieuwe map: $NEW_SITE_PATH"
echo "Nieuwe nginx config: $NEW_NGINX_CONF"
echo "Nieuwe PHP-FPM config: $NEW_PHPFPM_CONF"