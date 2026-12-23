#!/bin/bash
# Übernimmt die bestätigten Himmelskarten-Texte und Bluesky-Historie.
set -euo pipefail
umask 027
cd "$(dirname "$0")/.."
base=/var/www/htdocs_dungeon
config=/etc/dungeon/config.php
[[ $EUID == 0 && -f $base/app/server/history.php ]]
php -l server/correct-history.php
backup=$(mktemp -d /root/dungeon-himmelskarten.XXXXXXXX)
mariadb-dump --defaults-file=/etc/mysql/debian.cnf --protocol=socket --single-transaction dungeon > "$backup/dungeon.sql"
chmod 600 "$backup/dungeon.sql"
install -g dungeon -m 640 server/correct-history.php "$base/app/server/"
patch=$(mktemp /var/lib/dungeon/private/himmelskarten.XXXXXXXX.json)
install -o dungeon -g dungeon -m 600 himmelskarten-korrektur.json "$patch"
runuser -u dungeon -- php "$base/app/server/correct-history.php" "$config" "$patch"
runuser -u dungeon -- php "$base/app/server/correct-history.php" "$config" "$patch" --apply
echo "Fertig. Sicherung in $backup. Himmelskarten im Editor erneut zentral laden."
