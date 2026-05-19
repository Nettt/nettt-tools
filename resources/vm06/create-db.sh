#!/bin/bash

set -euo pipefail

NAME="${1:-}"

if [ -z "$NAME" ]; then
  echo "Usage: ./create-db.sh NAME"
  exit 1
fi

# MySQL identifier-validatie: alleen a-z, 0-9, underscore. Max 32 chars (mysql.user.User limiet).
# Dit dicht óók de SQL-injectie-vector op de CREATE/GRANT-regels hieronder af.
if ! [[ "$NAME" =~ ^[a-z][a-z0-9_]{0,31}$ ]]; then
  echo "FOUT: NAME moet beginnen met a-z en alleen a-z, 0-9 of _ bevatten (max 32 chars)."
  exit 1
fi

DBNAAM="$NAME"
DBUSER="$NAME"

# Check of database bestaat
DB_EXISTS=$(sudo mysql -N -B -e "SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME='$DBNAAM';")

if [ "$DB_EXISTS" == "$DBNAAM" ]; then
  echo "Database '$DBNAAM' already exists."
  exit 1
fi

# Check of user bestaat
USER_EXISTS=$(sudo mysql -N -B -e "SELECT User FROM mysql.user WHERE User='$DBUSER' AND Host='localhost';")

if [ "$USER_EXISTS" == "$DBUSER" ]; then
  echo "User '$DBUSER' already exists."
  exit 1
fi

# Genereer wachtwoord (24 chars, ~143 bits entropie)
DBWACHTWOORD=$(openssl rand -base64 36 | tr -dc 'A-Za-z0-9' | head -c 24)

echo "Creating database and user..."

sudo mysql <<MYSQL_SCRIPT
CREATE DATABASE \`$DBNAAM\` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER '$DBUSER'@'localhost' IDENTIFIED BY '$DBWACHTWOORD';
GRANT ALL PRIVILEGES ON \`$DBNAAM\`.* TO '$DBUSER'@'localhost';
FLUSH PRIVILEGES;
MYSQL_SCRIPT

echo ""
echo "DB_CONNECTION=mysql"
echo "DB_HOST=localhost"
echo "DB_PORT=3306"
echo "DB_DATABASE=$DBNAAM"
echo "DB_USERNAME=$DBUSER"
echo "DB_PASSWORD=$DBWACHTWOORD"
