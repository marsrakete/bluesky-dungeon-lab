#!/bin/bash
# Aktualisiert Anwendung, Katalog und Apache für öffentliche Spieladressen.
set -euo pipefail
umask 027
cd "$(dirname "$0")/.."
base=/var/www/htdocs_dungeon
config=/etc/dungeon/config.php
site=/etc/apache2/sites-available/dungeon.conf
[[ $EUID == 0 && -d $base/app/server && -d /var/lib/dungeon/play ]]
for file in server/*.php; do php -l "$file"; done
backup=$(mktemp -d /root/dungeon-spielen.XXXXXXXX)
cp -a "$site" "$backup/dungeon.conf"
cp -a "$base/app" "$backup/app"
echo "Sicherung in $backup"

# Stellt Anwendung und Apache bei einem Fehler wieder her.
# Keine Parameter. Beendet mit Fehlerstatus, neue Katalogdateien bleiben bestehen.
rollback() {
    trap - ERR
    set +e
    cp -a "$backup/app/." "$base/app/"
    cp -a "$backup/dungeon.conf" "$site"
    systemctl reload php8.4-fpm
    apache2ctl configtest && systemctl reload apache2
    echo "Update fehlgeschlagen. Rücksetzung prüfen. Sicherung in $backup" >&2
    exit 1
}
trap rollback ERR
install -m 640 -g dungeon server/*.php server/consent.html "$base/app/server/"
install -m 640 -g dungeon index.html "$base/app/index.html"
runuser -u dungeon -- php "$base/app/server/migrate-releases.php" "$config"
install -m 644 deploy/dungeon.conf "$site"
apache2ctl configtest
systemctl reload php8.4-fpm
systemctl reload apache2
curl -fsS --max-time 10 https://dungeon.marsrakete.de/spielen/ > /dev/null
trap - ERR
echo "Öffentliche Übersicht aktiv unter https://dungeon.marsrakete.de/spielen/"
