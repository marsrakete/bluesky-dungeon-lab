#!/bin/bash
# Korrigiert öffentliche Favicon-Auslieferung und Seitenverweise.
set -euo pipefail
umask 027
cd "$(dirname "$0")/.."
base=/var/www/htdocs_dungeon
[[ $EUID == 0 && -d $base/app/server ]]
for file in server/index.php server/accounts.php server/account-page.php server/auth.php server/player.php server/catalog-page.php server/consent.html; do php -l "$file"; done
backup=$(mktemp -d /root/dungeon-favicon.XXXXXXXX)
cp -a "$base/app" "$backup/app"

# Stellt die betroffenen Anwendungsdateien bei einem Fehler wieder her.
# Keine Parameter. Beendet mit Fehlerstatus.
rollback() {
    trap - ERR
    set +e
    cp -a "$backup/app/." "$base/app/"
    systemctl reload php8.4-fpm
    echo "Favicon-Update fehlgeschlagen. Rücksetzung prüfen. Sicherung in $backup" >&2
    exit 1
}
trap rollback ERR
install -g dungeon -m 640 server/index.php server/accounts.php server/account-page.php server/auth.php server/player.php server/catalog-page.php server/consent.html "$base/app/server/"
install -g dungeon -m 640 index.html favicon.svg favicon-32.png favicon.ico apple-touch-icon.png "$base/app/"
systemctl reload php8.4-fpm
for icon in favicon.svg favicon-32.png favicon.ico apple-touch-icon.png; do
    code=$(curl -sS --max-time 10 -o /dev/null -w '%{http_code}' "https://dungeon.marsrakete.de/$icon?v=2")
    [[ $code == 200 ]]
done
trap - ERR
echo "Favicon aktiv. Browserseite neu laden. Sicherung in $backup"
