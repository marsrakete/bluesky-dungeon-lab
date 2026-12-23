#!/bin/bash
# Aktiviert direkt geöffnete Serverprojekte und automatische Speicherung.
set -euo pipefail
umask 027
cd "$(dirname "$0")/.."
base=/var/www/htdocs_dungeon
[[ $EUID == 0 && -d $base/app/server && -f /etc/dungeon/config.php ]]
for file in server/*.php; do php -l "$file"; done
stage=$(mktemp -d "$base/.projektablauf.XXXXXXXX")
chgrp dungeon "$stage"
chmod 750 "$stage"
cp -a "$base/app" "$stage/neu"
install -g dungeon -m 640 server/*.php server/consent.html "$stage/neu/server/"
install -g dungeon -m 640 index.html history-recovery.js project-session.js bluesky-dungeon-lab.schema.json "$stage/neu/"
backup=$(mktemp -d /root/dungeon-projektablauf.XXXXXXXX)
echo "Vorherige Anwendung wird unter $backup/app gesichert."

# Stellt die vorherige Anwendung bei einem fehlgeschlagenen Wechsel wieder her.
# Keine Parameter. Beendet mit Fehlerstatus.
rollback() {
    trap - ERR
    set +e
    if [[ -d $stage/alt ]]; then
        if [[ -d $base/app ]]; then mv -T "$base/app" "$stage/fehlgeschlagen"; fi
        mv -T "$stage/alt" "$base/app"
        systemctl reload php8.4-fpm
    fi
    echo "Update fehlgeschlagen. Rücksetzung prüfen. Arbeitsverzeichnis $stage" >&2
    exit 1
}
trap rollback ERR
mv -T "$base/app" "$stage/alt"
mv -T "$stage/neu" "$base/app"
systemctl reload php8.4-fpm
curl --retry 3 --retry-all-errors --max-time 10 -fsSL https://dungeon.marsrakete.de/ | grep -F 'In der Werkstatt anmelden' >/dev/null
trap - ERR
mv -T "$stage/alt" "$backup/app"
rmdir "$stage"
echo "Automatische Projektspeicherung aktiv. Editor neu laden. Datenbank, Medien und öffentliche Spielversionen wurden nicht verändert."
