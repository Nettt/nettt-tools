#!/bin/bash

# Usage: sudo replace-nginx-conf.sh <site> <nginx-conf>
#
# Wordt aangeroepen door `php artisan nettt:vm06-repair-hostnames`. Vervangt
# /etc/nginx/conf.d/<site>.conf door de gegenereerde config, met backup,
# `nginx -t` en automatische rollback als de test faalt.
#
# Voorbeeld:
# sudo replace-nginx-conf.sh www.nettt.nl /tmp/nettt-vm06/www.nettt.nl.conf

set -euo pipefail

if [ "$EUID" -ne 0 ]; then
  echo "Dit script moet als root worden uitgevoerd."
  echo "Gebruik: sudo $0 <site> <nginx-conf>"
  exit 1
fi

SITE="${1:-}"
NGINX_SOURCE="${2:-}"

if [ -z "$SITE" ] || [ -z "$NGINX_SOURCE" ]; then
  echo "Gebruik: $0 <site> <nginx-conf>"
  exit 1
fi

if [[ ! "$SITE" =~ ^[a-z0-9.-]+$ ]]; then
  echo "FOUT: ongeldige sitenaam: $SITE"
  exit 1
fi

NGINX_CONF="/etc/nginx/conf.d/$SITE.conf"
BACKUP_DIR="/home/nettt/backups/nginx"
BACKUP="$BACKUP_DIR/$SITE.conf.bak-$(date +%Y%m%d-%H%M%S)"

if [ ! -f "$NGINX_CONF" ]; then
  echo "FOUT: nginx config bestaat niet: $NGINX_CONF"
  exit 1
fi

if [ ! -f "$NGINX_SOURCE" ]; then
  echo "FOUT: nieuwe nginx config niet gevonden: $NGINX_SOURCE"
  exit 1
fi

mkdir -p "$BACKUP_DIR"
cp -p "$NGINX_CONF" "$BACKUP"
echo "Backup: $BACKUP"

install -m 644 -o root -g root "$NGINX_SOURCE" "$NGINX_CONF"

if ! nginx -t; then
  cp -p "$BACKUP" "$NGINX_CONF"
  echo "FOUT: nginx config test mislukt — oude config teruggezet."
  exit 1
fi

systemctl reload nginx
rm -f "$NGINX_SOURCE"
echo "KLAAR! $NGINX_CONF vervangen en nginx herladen."
echo "Terugdraaien: sudo cp -p $BACKUP $NGINX_CONF && sudo nginx -t && sudo systemctl reload nginx"
