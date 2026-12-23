#!/bin/bash
# Aktiviert die Historien-Wiederherstellung und übernimmt eindeutige öffentliche Funde.
set -euo pipefail
umask 027
cd "$(dirname "$0")/.."
base=/var/www/htdocs_dungeon
config=/etc/dungeon/config.php
[[ $EUID == 0 && -d $base/app/server && -d /var/lib/dungeon/private ]]
for file in server/*.php; do php -l "$file"; done
backup=$(mktemp -d /root/dungeon-historie.XXXXXXXX)
cp -a "$base/app" "$backup/app"
mariadb-dump --defaults-file=/etc/mysql/debian.cnf --protocol=socket --single-transaction dungeon > "$backup/dungeon.sql"
chmod 600 "$backup/dungeon.sql"
install -g dungeon -m 640 server/*.php server/consent.html "$base/app/server/"
install -g dungeon -m 640 index.html history-recovery.js bluesky-dungeon-lab.schema.json "$base/app/"
batch=$(mktemp -d /var/lib/dungeon/private/geschichten.XXXXXXXX)
chown dungeon:dungeon "$batch"
for file in Spielgeschichten/*.json; do install -o dungeon -g dungeon -m 600 "$file" "$batch/"; done
echo "JSON-Projekte übernehmen, vorhandene identische Projekte wiederverwenden"
if ! runuser -u dungeon -- php -d memory_limit=512M "$base/app/server/import-projects.php" "$config" "$batch" --apply; then
    echo "Einzelne Projekte benötigen Prüfung. Erfolgreiche Importe bleiben erhalten, abweichende Entwürfe wurden nicht überschrieben."
fi
sourcefile=$(mktemp /var/lib/dungeon/private/bsky-reimport.XXXXXXXX.json)
install -o dungeon -g dungeon -m 600 bluesky-history-reimport.json "$sourcefile"
echo "Vorprüfung der eindeutigen Zuordnungen"
runuser -u dungeon -- php "$base/app/server/restore-history.php" "$config" "$sourcefile"
echo "Historie übernehmen"
runuser -u dungeon -- php "$base/app/server/restore-history.php" "$config" "$sourcefile" --apply
systemctl reload php8.4-fpm
echo "Update aktiv. Sicherung in $backup. Prüffälle im Editor unter Veröffentlichen → Bluesky-Historie wiederherstellen."
