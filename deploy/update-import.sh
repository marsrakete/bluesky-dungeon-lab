#!/bin/bash
# Aktualisiert die Anwendung und importiert die mitgelieferten Geschichten.
set -euo pipefail
umask 027
cd "$(dirname "$0")/.."
base=/var/www/htdocs_dungeon
config=/etc/dungeon/config.php
[[ $EUID == 0 && -d $base/app/server && -d /var/lib/dungeon/private ]]
for file in server/*.php; do php -l "$file"; done
backup=$(mktemp -d /root/dungeon-import.XXXXXXXX)
cp -a "$base/app" "$backup/app"
mariadb-dump --defaults-file=/etc/mysql/debian.cnf --protocol=socket --single-transaction dungeon > "$backup/dungeon.sql"
chmod 600 "$backup/dungeon.sql"
install -g dungeon -m 640 server/*.php server/consent.html "$base/app/server/"
install -g dungeon -m 640 index.html "$base/app/index.html"
batch=$(mktemp -d /var/lib/dungeon/private/import.XXXXXXXX)
chown dungeon:dungeon "$batch"
for file in Spielgeschichten/*.json; do install -o dungeon -g dungeon -m 600 "$file" "$batch/"; done
echo "Importanalyse"
runuser -u dungeon -- php -d memory_limit=512M "$base/app/server/import-projects.php" "$config" "$batch"
echo "Import starten"
runuser -u dungeon -- php -d memory_limit=512M "$base/app/server/import-projects.php" "$config" "$batch" --apply
systemctl reload php8.4-fpm
echo "Import abgeschlossen. Sicherung in $backup. Quelldateien in $batch. Editor neu laden."
