#!/bin/bash

# Usage: sudo change-domain.sh <oud-domein> <nieuw-canonical-domein> <nginx-conf> <hostnaam...>
#
# Wordt aangeroepen door `php artisan nettt:vm06-change-domain`. Die bepaalt de
# hostnames (www bij een hoofddomein, nooit www bij subdomeinen) en genereert
# de nieuwe nginx-config op basis van de bestaande (maatwerk blijft behouden).
# Dit script installeert die config alleen; het bedenkt zelf geen hostnames.
#
# Voorbeeld:
# sudo change-domain.sh test.craithlab.com www.craithlab.com /tmp/nettt-vm06/www.craithlab.com.conf \
#   www.craithlab.com craithlab.com store.craithlab.com qr.craithlab.com

set -euo pipefail

if [ "$EUID" -ne 0 ]; then
  echo "Dit script moet als root worden uitgevoerd."
  echo "Gebruik: sudo $0 <oud-domein> <nieuw-canonical-domein> <nginx-conf> <hostnaam...>"
  exit 1
fi

OLD_DOMAIN="${1:-}"
NEW_DOMAIN="${2:-}"
NGINX_SOURCE="${3:-}"

if [ -z "$OLD_DOMAIN" ] || [ -z "$NEW_DOMAIN" ] || [ -z "$NGINX_SOURCE" ] || [ "$#" -lt 4 ]; then
  echo "Gebruik: $0 <oud-domein> <nieuw-canonical-domein> <nginx-conf> <hostnaam...>"
  exit 1
fi

shift 3
HOSTNAMES=("$@")

if [ "${HOSTNAMES[0]}" != "$NEW_DOMAIN" ]; then
  echo "FOUT: de eerste hostnaam (${HOSTNAMES[0]}) moet het nieuwe canonical domein ($NEW_DOMAIN) zijn."
  exit 1
fi

if [ ! -f "$NGINX_SOURCE" ]; then
  echo "FOUT: nginx-config niet gevonden: $NGINX_SOURCE"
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
NEW_DEHYDRATED_ENTRY="${HOSTNAMES[*]}"
BACKUP_DIR="/home/nettt/backups/nginx"
TIMESTAMP="$(date +%Y%m%d-%H%M%S)"

echo "### DOMEIN WIJZIGEN ###"
echo "Van: $OLD_DOMAIN"
echo "Naar: $NEW_DOMAIN"
echo "Hostnames: $NEW_DEHYDRATED_ENTRY"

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

echo "# PHP-FPM CONFIG"
if [ -f "$OLD_PHPFPM_CONF" ] && [ "$OLD_PHPFPM_CONF" != "$NEW_PHPFPM_CONF" ]; then
  mv "$OLD_PHPFPM_CONF" "$NEW_PHPFPM_CONF"
fi
if [ ! -f "$NEW_PHPFPM_CONF" ]; then
  echo "FOUT: PHP-FPM config ontbreekt: $NEW_PHPFPM_CONF"
  exit 1
fi
sed -i "s|/srv/www/sites/$OLD_SITE_DIR|/srv/www/sites/$NEW_SITE_DIR|g" "$NEW_PHPFPM_CONF"

echo "# DEHYDRATED DOMAINS"
if [ -f "$DOMAINS_FILE" ]; then
  # Exacte match op het eerste veld (geen regex): de regel van het oude domein
  # en een eventuele eerdere regel van het nieuwe domein worden vervangen.
  TMP_DOMAINS="$(mktemp)"
  awk -v old="$OLD_DOMAIN" -v oldwww="www.$OLD_DOMAIN" -v new="$NEW_DOMAIN" \
    '$1 != old && $1 != oldwww && $1 != new' "$DOMAINS_FILE" > "$TMP_DOMAINS"
  echo "$NEW_DEHYDRATED_ENTRY" >> "$TMP_DOMAINS"
  cat "$TMP_DOMAINS" > "$DOMAINS_FILE"
  rm -f "$TMP_DOMAINS"
  echo "domains.txt bijgewerkt: $NEW_DEHYDRATED_ENTRY"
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
# Het certificaat wordt aangevraagd vóórdat de nieuwe nginx-config actief is:
# nieuwe namen worden via de default server gevalideerd, en er blijft nooit
# een config staan die naar een niet-bestaand certificaat verwijst.
if ! dehydrated -c --domain "$NEW_DEHYDRATED_ENTRY"; then
  echo "FOUT: dehydrated kon geen certificaat uitgeven voor $NEW_DEHYDRATED_ENTRY."
  exit 1
fi

echo "# NGINX CONFIG"
mkdir -p "$BACKUP_DIR"
if [ -f "$OLD_NGINX_CONF" ]; then
  cp -p "$OLD_NGINX_CONF" "$BACKUP_DIR/$OLD_DOMAIN.conf.bak-$TIMESTAMP"
  echo "Oude nginx config geback-upt: $BACKUP_DIR/$OLD_DOMAIN.conf.bak-$TIMESTAMP"
fi
if [ -f "$NEW_NGINX_CONF" ] && [ "$OLD_NGINX_CONF" != "$NEW_NGINX_CONF" ]; then
  cp -p "$NEW_NGINX_CONF" "$BACKUP_DIR/$NEW_DOMAIN.conf.bak-$TIMESTAMP"
  echo "Bestaande nieuwe nginx config geback-upt: $BACKUP_DIR/$NEW_DOMAIN.conf.bak-$TIMESTAMP"
fi

install -m 644 -o root -g root "$NGINX_SOURCE" "$NEW_NGINX_CONF"
if [ -f "$OLD_NGINX_CONF" ] && [ "$OLD_NGINX_CONF" != "$NEW_NGINX_CONF" ]; then
  rm -f "$OLD_NGINX_CONF"
fi
echo "Nginx configuratie geïnstalleerd: $NEW_NGINX_CONF"

echo "# CONFIG TEST"
if ! nginx -t; then
  echo "FOUT: nginx config test mislukt — nginx config teruggedraaid."
  rm -f "$NEW_NGINX_CONF"
  if [ -f "$BACKUP_DIR/$OLD_DOMAIN.conf.bak-$TIMESTAMP" ]; then
    cp -p "$BACKUP_DIR/$OLD_DOMAIN.conf.bak-$TIMESTAMP" "$OLD_NGINX_CONF"
  fi
  if [ -f "$BACKUP_DIR/$NEW_DOMAIN.conf.bak-$TIMESTAMP" ]; then
    cp -p "$BACKUP_DIR/$NEW_DOMAIN.conf.bak-$TIMESTAMP" "$NEW_NGINX_CONF"
  fi
  exit 1
fi
php-fpm -t

echo "# RELOAD"
systemctl reload php-fpm
systemctl reload nginx
rm -f "$NGINX_SOURCE"

echo "KLAAR!"
echo "Nieuwe map: $NEW_SITE_PATH"
echo "Nieuwe nginx config: $NEW_NGINX_CONF"
echo "Nieuwe PHP-FPM config: $NEW_PHPFPM_CONF"
echo "Bereikbaar op: https://$NEW_DOMAIN"
