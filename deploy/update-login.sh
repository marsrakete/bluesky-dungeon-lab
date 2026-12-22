#!/bin/bash
# Bestehende Tiger-Installation auf persönliche Konten umstellen.
set -euo pipefail
umask 027
cd "$(dirname "$0")/.."
base=/var/www/htdocs_dungeon
config=/etc/dungeon/config.php
[[ $EUID == 0 && -d $base/app/server && ! -L $base/app && -f $config ]]
[[ -d /var/lib/dungeon/private && -d /var/lib/dungeon/play ]]
grep -qF "$base/app/server/index.php" "$base/www/index.php"
for file in server/*.php server/consent.html; do php -l "$file"; done

# Die bestehende Anwendung bleibt bis nach der Kontoübernahme aktiv.
stage=$(mktemp -d "$base/.login.XXXXXXXX")
chgrp dungeon "$stage"
chmod 750 "$stage"
cp -a "$base/app" "$stage/neu"
install -g dungeon -m 640 server/*.php server/consent.html "$stage/neu/server/"
install -g dungeon -m 640 index.html "$stage/neu/index.html"
mariadb --defaults-file=/etc/mysql/debian.cnf --protocol=socket dungeon < server/schema.sql
cd /
runuser -u dungeon -- php "$stage/neu/server/setup.php" "$config"
mariadb --defaults-file=/etc/mysql/debian.cnf --protocol=socket dungeon -e \
    "SELECT username,role_code,active FROM lab_users ORDER BY username;"
admins=$(mariadb --defaults-file=/etc/mysql/debian.cnf --protocol=socket -N -B dungeon \
    -e "SELECT COUNT(*) FROM lab_users WHERE active=1 AND role_code='admin'")
[[ $admins -gt 0 ]]
backup=$(mktemp -d /root/dungeon-login.XXXXXXXX)
echo "Ziel für die bisherige Anwendung $backup/app"

# Stellt beim fehlgeschlagenen Wechsel die frühere App wieder her.
# Keine Parameter. Beendet das Skript mit einem Fehlerstatus.
rollback() {
    trap - ERR
    if [[ -d $stage/alt ]]; then
        if [[ -d $base/app ]]; then mv -T "$base/app" "$stage/fehlgeschlagen"; fi
        mv -T "$stage/alt" "$base/app"
        systemctl reload php8.4-fpm
    fi
    echo "Anwendungswechsel fehlgeschlagen. Vorherigen Stand prüfen." >&2
    exit 1
}
trap rollback ERR
mv -T "$base/app" "$stage/alt"
mv -T "$stage/neu" "$base/app"
systemctl reload php8.4-fpm
host=dungeon.marsrakete.de
url="https://$host"
curl --retry 3 --retry-all-errors --max-time 10 -fsSL "$url/" | grep -F 'In der Werkstatt anmelden' >/dev/null
curl -fsS --max-time 10 "$url/.well-known/oauth-protected-resource/mcp" | grep -F "$url/mcp" >/dev/null
trap - ERR
mv -T "$stage/alt" "$backup/app"
rmdir "$stage"
echo "Login aktiv. Anmeldung mit dem bisherigen Editorzugang unter $url/"
