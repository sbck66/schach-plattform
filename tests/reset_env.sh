#!/bin/bash
# Setzt die lokale Testumgebung zurück: leere Datenbank, frisch entpacktes Installationspaket.
# Aufruf: tests/reset_env.sh dist/schach-install-<version>.zip
set -e
ZIP=$(readlink -f "$1")
sudo -n mysql -e "DROP DATABASE IF EXISTS schach_test; CREATE DATABASE schach_test CHARACTER SET utf8mb4;
  CREATE USER IF NOT EXISTS 'schach'@'localhost' IDENTIFIED BY 'geheim123'; GRANT ALL ON schach_test.* TO 'schach'@'localhost';"
sudo -n rm -rf /var/www/html/schach
T=$(mktemp -d); (cd "$T" && unzip -q "$ZIP" && sudo -n cp -r schach /var/www/html/); rm -rf "$T"
sudo -n chown -R www-data:www-data /var/www/html/schach
echo "Testumgebung zurückgesetzt mit $(basename "$ZIP")"
