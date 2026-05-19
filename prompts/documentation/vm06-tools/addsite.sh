#!/bin/bash
set -euo pipefail

# Usage: ./deploy.sh domein.nl klantnaam
# klantnaam = projectnaam (alleen a-z)

if [ "$EUID" -ne 0 ]; then
  echo "Dit script moet als root worden uitgevoerd."
  echo "Gebruik: sudo $0 domein.nl klantnaam"
  exit 1
fi

DOMEIN="${1:-}"
KLANT="${2:-}"

if [ -z "$DOMEIN" ] || [ -z "$KLANT" ]; then
  echo "Gebruik: $0 domein.nl klantnaam"
  exit 1
fi

# Check if domain starts with www. and extract non-www variant
if [[ "$DOMEIN" == www.* ]]; then
  DOMEIN_NOWWW="${DOMEIN#www.}"
  SERVER_NAME="$DOMEIN $DOMEIN_NOWWW"
  DEHYDRATED_ENTRY="$DOMEIN $DOMEIN_NOWWW"
  SITE_DIR="$DOMEIN"
else
  SERVER_NAME="$DOMEIN"
  DEHYDRATED_ENTRY="$DOMEIN"
  SITE_DIR="$DOMEIN"
fi

echo "### WEBSITE AANMAKEN OP VM06.NETTT.NL ###"

echo "# MAPPEN AANMAKEN"
mkdir -p /srv/www/sites/$SITE_DIR/public
echo "Map /srv/www/sites/$SITE_DIR/public aangemaakt."

chown -R nettt:nettt "/srv/www/sites/$SITE_DIR"
find "/srv/www/sites/$SITE_DIR" -type d -exec chmod 755 {} \;
find "/srv/www/sites/$SITE_DIR" -type f -exec chmod 644 {} \;

echo "# NGINX CONFIGURATIE"
cp /etc/nginx/conf.d/template /etc/nginx/conf.d/$DOMEIN.conf

# Replace server_name _DOMEIN_; with the correct server name(s)
sed -i "s/server_name _DOMEIN_;/server_name $SERVER_NAME;/g" /etc/nginx/conf.d/"$DOMEIN".conf

# Replace root path with correct directory
sed -i "s|root /srv/www/sites/_DOMEIN_/public;|root /srv/www/sites/$SITE_DIR/public;|g" /etc/nginx/conf.d/"$DOMEIN".conf

# Replace certificate paths with the primary domain
sed -i "s|/etc/dehydrated/certs/_DOMEIN_/|/etc/dehydrated/certs/$DOMEIN/|g" /etc/nginx/conf.d/"$DOMEIN".conf

# Replace pool name
sed -i "s/_KLANT_/$KLANT/g" /etc/nginx/conf.d/"$DOMEIN".conf
echo "Nginx configuratie aangemaakt: /etc/nginx/conf.d/$DOMEIN.conf"

echo "# SSL CONFIGURATIE"
if ! grep -qF "$DEHYDRATED_ENTRY" /etc/dehydrated/domains.txt; then
  echo "$DEHYDRATED_ENTRY" >> /etc/dehydrated/domains.txt
  echo "Domein toegevoegd aan domains.txt: $DEHYDRATED_ENTRY"
fi

# DNS-check vooraf — anders faalt http-01 challenge zonder duidelijke melding
SERVER_IP=$(curl -4 -s https://ifconfig.me)
if [ -z "$SERVER_IP" ]; then
  echo "FOUT: kon publiek IPv4-adres van deze server niet bepalen."
  exit 1
fi

if ! dig +short "$DOMEIN" A | grep -qx "$SERVER_IP"; then
  DOMAIN_IPS=$(dig +short "$DOMEIN" A | paste -sd ',' -)
  echo "FOUT: $DOMEIN wijst naar '${DOMAIN_IPS:-<geen A-record>}', niet naar deze server ($SERVER_IP)."
  echo "Stel eerst de DNS in en draai het script opnieuw."
  exit 1
fi

if ! dehydrated -c --domain "$DEHYDRATED_ENTRY"; then
  echo "FOUT: dehydrated kon geen certificaat uitgeven voor $DOMEIN."
  exit 1
fi
echo "Let's Encrypt certificaat geactiveerd!"

echo "# PHP-FPM CONFIGURATIE"
cp /etc/php-fpm.d/template /etc/php-fpm.d/"$DOMEIN".conf

# Replace directory path
sed -i "s|/srv/www/sites/_DOMEIN_|/srv/www/sites/$SITE_DIR|g" /etc/php-fpm.d/"$DOMEIN".conf

# Replace pool name
sed -i "s/_KLANT_/$KLANT/g" /etc/php-fpm.d/"$DOMEIN".conf
echo "PHP-FPM configuratie aangemaakt: /etc/php-fpm.d/$DOMEIN.conf"

echo "# CONFIG RELOAD"
nginx -t   # eerst valideren — faalt direct met set -e als config kapot is
systemctl reload php-fpm nginx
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
