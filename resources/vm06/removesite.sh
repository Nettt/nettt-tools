#!/bin/bash

# Usage: ./remove_site.sh domein.nl

set -euo pipefail

if [ "$EUID" -ne 0 ]; then
  echo "Dit script moet als root worden uitgevoerd."
  echo "Gebruik: sudo $0 domein.nl"
  exit 1
fi

DOMEIN="${1:-}"

if [ -z "$DOMEIN" ]; then
  echo "Gebruik: $0 domein.nl"
  exit 1
fi

SITE_DIR="$DOMEIN"
NGINX_CONF="/etc/nginx/conf.d/$DOMEIN.conf"
PHP_FPM_CONF="/etc/php-fpm.d/$DOMEIN.conf"
SITE_PATH="/srv/www/sites/$SITE_DIR"
CERT_PATH="/etc/dehydrated/certs/$DOMEIN"

echo "### WEBSITE VERWIJDEREN OP VM06.NETTT.NL ###"
echo ""
echo "Domein: $DOMEIN"
echo "Site map: $SITE_PATH"
echo "Nginx config: $NGINX_CONF"
echo "PHP-FPM config: $PHP_FPM_CONF"
echo "Certificaat: $CERT_PATH"
echo ""
read -p "Weet je zeker dat je dit wilt verwijderen? (ja/nee): " CONFIRM

if [ "$CONFIRM" != "ja" ]; then
  echo "Afgebroken."
  exit 0
fi

echo ""
echo "# SITE DIRECTORY VERWIJDEREN"
if [ -d "$SITE_PATH" ]; then
  rm -rf "$SITE_PATH"
  echo "Site map verwijderd."
else
  echo "Site map niet gevonden."
fi

echo "# NGINX CONFIG VERWIJDEREN"
if [ -f "$NGINX_CONF" ]; then
  rm -f "$NGINX_CONF"
  echo "Nginx config verwijderd."
else
  echo "Nginx config niet gevonden."
fi

echo "# PHP-FPM CONFIG VERWIJDEREN"
if [ -f "$PHP_FPM_CONF" ]; then
  rm -f "$PHP_FPM_CONF"
  echo "PHP-FPM config verwijderd."
else
  echo "PHP-FPM config niet gevonden."
fi

echo "# SSL CERTIFICATEN VERWIJDEREN"
if [ -d "$CERT_PATH" ]; then
  rm -rf "$CERT_PATH"
  echo "Certificaat map verwijderd."
else
  echo "Certificaat map niet gevonden."
fi

echo "# DOMEIN UIT DEHYDRATED VERWIJDEREN"
# Exacte match op het eerste veld (geen regex/prefix): alleen de regel van dit
# domein verdwijnt, ook als die meerdere hostnames bevat (www, redirects, aliassen).
TMP_DOMAINS="$(mktemp)"
awk -v domain="$DOMEIN" '$1 != domain' /etc/dehydrated/domains.txt > "$TMP_DOMAINS"
cat "$TMP_DOMAINS" > /etc/dehydrated/domains.txt
rm -f "$TMP_DOMAINS"
echo "Domein verwijderd uit domains.txt"

echo "# CRONJOB VERWIJDEREN"

CRON_PATH="/srv/www/sites/$SITE_DIR/current"
CRON_USER="nettt"

if ! id "$CRON_USER" >/dev/null 2>&1; then
  echo "Waarschuwing: systeem-user '$CRON_USER' bestaat niet — cron-cleanup overgeslagen."
else
  # Cron is door addsite.sh in nettt's crontab gezet, niet root's — dus ook
  # hier opruimen onder dezelfde user, anders blijft er een zombie-entry staan.
  TMP_CRON="$(mktemp)"
  sudo -u "$CRON_USER" crontab -l 2>/dev/null | grep -v "$CRON_PATH" > "$TMP_CRON" || true
  sudo -u "$CRON_USER" crontab "$TMP_CRON"
  rm -f "$TMP_CRON"
  echo "Cronjob verwijderd voor $DOMEIN (user: $CRON_USER)"
fi

if crontab -l 2>/dev/null | grep -F "$CRON_PATH" > /dev/null; then
  echo "LET OP: er staat nog een cron voor $DOMEIN in de root-crontab — handmatig verwijderen."
fi

echo "# CONFIG RELOAD"
nginx -t
systemctl reload php-fpm
systemctl reload nginx
echo "PHP-FPM en Nginx herladen"

echo ""
echo "KLAAR! Website $DOMEIN is verwijderd."
