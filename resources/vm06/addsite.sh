#!/bin/bash
set -euo pipefail

# Usage: sudo addsite.sh <canonical-domein> <klantnaam> <nginx-conf> <hostnaam...>
#
# Wordt aangeroepen door `php artisan nettt:vm06-new-site`. Die bepaalt de
# hostnames (www bij een hoofddomein, nooit www bij subdomeinen) en genereert
# de complete nginx-config met alle redirects. Dit script installeert die
# config alleen; het bedenkt zelf geen hostnames of redirects.
#
# canonical-domein = de host waarop de site draait (bv. www.craithlab.com)
# klantnaam        = projectnaam (a-z, 0-9, -), ook de PHP-FPM pool
# nginx-conf       = pad naar de gegenereerde config (bv. /tmp/nettt-vm06/www.craithlab.com.conf)
# hostnaam...      = alle namen voor het certificaat, canonical eerst
#                    (bv. www.craithlab.com craithlab.com store.craithlab.com)

if [ "$EUID" -ne 0 ]; then
  echo "Dit script moet als root worden uitgevoerd."
  echo "Gebruik: sudo $0 <canonical-domein> <klantnaam> <nginx-conf> <hostnaam...>"
  exit 1
fi

DOMEIN="${1:-}"
KLANT="${2:-}"
NGINX_SOURCE="${3:-}"

if [ -z "$DOMEIN" ] || [ -z "$KLANT" ] || [ -z "$NGINX_SOURCE" ] || [ "$#" -lt 4 ]; then
  echo "Gebruik: $0 <canonical-domein> <klantnaam> <nginx-conf> <hostnaam...>"
  exit 1
fi

shift 3
HOSTNAMES=("$@")

if [ "${HOSTNAMES[0]}" != "$DOMEIN" ]; then
  echo "FOUT: de eerste hostnaam (${HOSTNAMES[0]}) moet het canonical domein ($DOMEIN) zijn."
  exit 1
fi

if [ ! -f "$NGINX_SOURCE" ]; then
  echo "FOUT: nginx-config niet gevonden: $NGINX_SOURCE"
  exit 1
fi

SITE_DIR="$DOMEIN"
NGINX_CONF="/etc/nginx/conf.d/$DOMEIN.conf"
DOMAINS_FILE="/etc/dehydrated/domains.txt"
DEHYDRATED_ENTRY="${HOSTNAMES[*]}"

echo "### WEBSITE AANMAKEN OP VM06.NETTT.NL ###"
echo "Canonical: $DOMEIN"
echo "Hostnames: $DEHYDRATED_ENTRY"

echo "# MAPPEN AANMAKEN"
mkdir -p "/srv/www/sites/$SITE_DIR/public"
echo "Map /srv/www/sites/$SITE_DIR/public aangemaakt."

chown -R nettt:nettt "/srv/www/sites/$SITE_DIR"
find "/srv/www/sites/$SITE_DIR" -type d -exec chmod 755 {} \;
find "/srv/www/sites/$SITE_DIR" -type f -exec chmod 644 {} \;

# DNS-check vooraf — anders faalt de http-01 challenge zonder duidelijke melding
echo "# DNS CONTROLEREN"
SERVER_IP=$(curl -4 -s https://ifconfig.me)
if [ -z "$SERVER_IP" ]; then
  echo "FOUT: kon publiek IPv4-adres van deze server niet bepalen."
  exit 1
fi

for HOST in "${HOSTNAMES[@]}"; do
  if ! dig +short "$HOST" A | grep -qx "$SERVER_IP"; then
    HOST_IPS=$(dig +short "$HOST" A | paste -sd ',' -)
    echo "FOUT: $HOST wijst naar '${HOST_IPS:-<geen A-record>}', niet naar deze server ($SERVER_IP)."
    echo "Stel eerst de DNS in en draai het script opnieuw."
    exit 1
  fi
  echo "$HOST wijst naar deze server."
done

echo "# SSL CONFIGURATIE"
# Exacte match op het eerste veld: een bestaande regel voor dit domein wordt
# vervangen (bv. als er een alias bijkomt), andere regels blijven onaangeroerd.
TMP_DOMAINS="$(mktemp)"
awk -v canonical="$DOMEIN" '$1 != canonical' "$DOMAINS_FILE" > "$TMP_DOMAINS"
echo "$DEHYDRATED_ENTRY" >> "$TMP_DOMAINS"
cat "$TMP_DOMAINS" > "$DOMAINS_FILE"
rm -f "$TMP_DOMAINS"
echo "domains.txt bijgewerkt: $DEHYDRATED_ENTRY"

# Het certificaat wordt aangevraagd vóórdat de nginx-config actief is: de
# http-01 challenge wordt dan door de default server beantwoord. Zo blijft er
# nooit een config staan die naar een niet-bestaand certificaat verwijst.
if ! dehydrated -c --domain "$DEHYDRATED_ENTRY"; then
  echo "FOUT: dehydrated kon geen certificaat uitgeven voor $DEHYDRATED_ENTRY."
  exit 1
fi
echo "Let's Encrypt certificaat geactiveerd!"

echo "# PHP-FPM CONFIGURATIE"
cp /etc/php-fpm.d/template /etc/php-fpm.d/"$DOMEIN".conf
sed -i "s|/srv/www/sites/_DOMEIN_|/srv/www/sites/$SITE_DIR|g" /etc/php-fpm.d/"$DOMEIN".conf
sed -i "s/_KLANT_/$KLANT/g" /etc/php-fpm.d/"$DOMEIN".conf
echo "PHP-FPM configuratie aangemaakt: /etc/php-fpm.d/$DOMEIN.conf"

echo "# NGINX CONFIGURATIE"
NGINX_BACKUP=""
if [ -f "$NGINX_CONF" ]; then
  mkdir -p /home/nettt/backups/nginx
  NGINX_BACKUP="/home/nettt/backups/nginx/$DOMEIN.conf.bak-$(date +%Y%m%d-%H%M%S)"
  cp -p "$NGINX_CONF" "$NGINX_BACKUP"
  echo "Bestaande nginx config geback-upt: $NGINX_BACKUP"
fi
install -m 644 -o root -g root "$NGINX_SOURCE" "$NGINX_CONF"
echo "Nginx configuratie geïnstalleerd: $NGINX_CONF"

echo "# CONFIG RELOAD"
if ! nginx -t; then
  echo "FOUT: nginx config test mislukt — wijziging teruggedraaid."
  if [ -n "$NGINX_BACKUP" ]; then
    cp -p "$NGINX_BACKUP" "$NGINX_CONF"
  else
    rm -f "$NGINX_CONF"
  fi
  exit 1
fi
systemctl reload php-fpm nginx
rm -f "$NGINX_SOURCE"
echo "PHP-FPM en Nginx herladen"

echo "# CRONJOB CONFIGURATIE"
CRON_PATH="/srv/www/sites/$SITE_DIR/current"
CRON_JOB="* * * * * [ -f \"$CRON_PATH/artisan\" ] && cd \"$CRON_PATH\" && php artisan schedule:run >> /dev/null 2>&1"
# Cron moet draaien als dezelfde user als PHP-FPM (nettt), anders krijg je
# Permission denied bij file_put_contents op storage/ — web en cron schrijven
# dan om de beurt met verschillende eigenaars.
CRON_USER="nettt"

if ! id "$CRON_USER" >/dev/null 2>&1; then
  echo "FOUT: systeem-user '$CRON_USER' bestaat niet — cron kan niet veilig worden geïnstalleerd."
  exit 1
fi

if sudo -u "$CRON_USER" crontab -l 2>/dev/null | grep -F "$CRON_PATH && php artisan schedule:run" > /dev/null; then
    echo "Cronjob bestaat al voor $SITE_DIR (user: $CRON_USER)"
else
  (sudo -u "$CRON_USER" crontab -l 2>/dev/null || true; echo "$CRON_JOB") | sudo -u "$CRON_USER" crontab -
  echo "Cronjob toegevoegd voor $SITE_DIR (user: $CRON_USER)"
fi

if crontab -l 2>/dev/null | grep -F "$CRON_PATH && php artisan schedule:run" > /dev/null; then
  echo "LET OP: dezelfde cron staat ook in de root-crontab — handmatig verwijderen om dubbele runs te voorkomen."
fi

echo "KLAAR! Website is geïnstalleerd op: /srv/www/sites/$SITE_DIR/public"
echo "Bereikbaar op: https://$DOMEIN"
