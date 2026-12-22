#!/bin/bash
# Einmaliger Umzug der bestehenden Tiger-Installation. Als root ausführen.
set -euo pipefail
umask 077
cd "$(dirname "$0")"
old=/srv/dungeon
new=/var/www/htdocs_dungeon
data=/var/lib/dungeon
site=/etc/apache2/sites-available/dungeon.conf
config=/etc/dungeon/config.php
renew=/etc/letsencrypt/renewal/dungeon.marsrakete.de.conf
[[ $EUID == 0 && -d $old && ! -L $old && ! -e $new && ! -L $new ]]
[[ ! -e $data && ! -L $data && -f dungeon.conf ]]
for path in /var/www /var/lib "$old/private" "$old/www/play"; do
    [[ -d $path && ! -L $path && $(stat -c %d "$old") == $(stat -c %d "$path") ]]
done
echo "5b711b11f743ee2c940681a270c8205aee843275c9be753b470a72611b7d10e5  $site" | sha256sum -c -
grep -qF "$old/private" "$config"
grep -qF "$old/www/play" "$config"
[[ $(getent passwd dungeon | cut -d: -f6) == "$old" ]]
for file in "$site" "$config" "$renew" "$old/www/index.php"; do
    [[ -f $file && ! -L $file ]]
    grep -qF "$old/" "$file"
done
apache2ctl configtest
backup=$(mktemp -d /root/dungeon-umzug.XXXXXXXX)
echo "Sicherung in $backup"
cp -a "$site" "$config" "$renew" "$old/www/index.php" "$backup/"

# Stellt bei einem Fehler Verzeichnis, Konfiguration und Home wieder her.
# Keine Parameter. Beendet das Skript mit Fehlerstatus.
rollback() {
    trap - ERR
    set +e
    if [[ -d $new && ! -e $old ]]; then
        mv -T "$new" "$old"
    fi
    if [[ -d $data/play && ! -e $old/www/play ]]; then
        mv -T "$data/play" "$old/www/play"
    fi
    if [[ -d $data/private && ! -e $old/private ]]; then
        mv -T "$data/private" "$old/private"
    fi
    if [[ -d $data ]]; then rmdir "$data"; fi
    cp -a "$backup/index.php" "$old/www/index.php"
    cp -a "$backup/config.php" "$config"
    cp -a "$backup/dungeon.conf" "$site"
    cp -a "$backup/dungeon.marsrakete.de.conf" "$renew"
    usermod -d "$old" dungeon
    systemctl reload php8.4-fpm
    apache2ctl configtest && systemctl reload apache2
    echo "Umzug fehlgeschlagen. Rücksetzung prüfen. Sicherung in $backup" >&2
    exit 1
}

# Der eigene FPM-Pool beendet ungenutzte Worker nach 20 Sekunden.
for attempt in {1..30}; do
    if ! pgrep -u dungeon >/dev/null; then break; fi
    sleep 1
done
usermod -d "$new" dungeon
trap rollback ERR
install -d -m 0711 -o root -g root "$data"
mv -T "$old/private" "$data/private"
mv -T "$old/www/play" "$data/play"
mv -T "$old" "$new"
sed -i "s|$old/|$new/|g" "$new/www/index.php" "$renew"
sed -i -e "s|$old/private|$data/private|g" -e "s|$old/www/play|$data/play|g" "$config"
install -m 644 dungeon.conf "$site"
php -l "$new/www/index.php"
php -l "$config"
runuser -u dungeon -- test -r "$new/app/server/index.php"
runuser -u dungeon -- test -r "$config"
runuser -u dungeon -- test -w "$data/private"
runuser -u dungeon -- test -w "$data/play"
runuser -u www-data -- test -x "$data/play"
runuser -u www-data -- test ! -x "$data/private"
apache2ctl configtest
systemctl reload php8.4-fpm
systemctl reload apache2
trap - ERR
echo "Umzug abgeschlossen. DocumentRoot $new/www, Nutzdaten $data"
