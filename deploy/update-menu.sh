#!/bin/bash
# Aktualisiert die Editor-Menüs. Als root aus dem entpackten Paket ausführen.
set -euo pipefail
cd "$(dirname "$0")/.."
target=/var/www/htdocs_dungeon/app/index.html
[[ $EUID == 0 && -f $target && ! -L $target ]]
backup=$(mktemp -d /root/dungeon-menue.XXXXXXXX)
cp -a "$target" "$backup/index.html"
install -g dungeon -m 640 index.html "$target"
systemctl reload php8.4-fpm
echo "Editor aktualisiert. Sicherung in $backup/index.html. Editor im Browser neu laden."
