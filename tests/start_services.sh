#!/bin/bash
# Startet MariaDB und Apache in der lokalen Testumgebung (falls nicht schon laufend).
sudo -n service mariadb start >/dev/null 2>&1 || (sudo -n mysqld_safe >/dev/null 2>&1 &)
sleep 2
sudo -n apachectl start >/dev/null 2>&1 || true
sleep 1
curl -s -o /dev/null -w "Apache: %{http_code}\n" http://localhost/schach/api/status.php
