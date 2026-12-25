#!/bin/bash
# Erstinstallation als root aus dem geprüften Paketverzeichnis.
set -euo pipefail
umask 027
cd "$(dirname "$0")/.."
test "$(id -u)" = 0
test ! -e /etc/dungeon
test ! -e /var/www/htdocs_dungeon
test ! -L /var/www/htdocs_dungeon
test ! -e /var/lib/dungeon
test ! -L /var/lib/dungeon
test ! -e /etc/apache2/sites-available/dungeon.conf
test ! -e /etc/php/8.4/fpm/pool.d/dungeon.conf
mariadb --defaults-file=/etc/mysql/debian.cnf --protocol=socket -e 'SELECT VERSION()'
id markus >/dev/null
id dungeon >/dev/null 2>&1 && exit 1
useradd --system --user-group --home-dir /var/www/htdocs_dungeon --shell /usr/sbin/nologin dungeon
install -d -m 0755 -g root /var/www/htdocs_dungeon /var/www/htdocs_dungeon/www
install -d -m 750 -g dungeon /etc/dungeon
install -d -m 2750 -o markus -g dungeon /var/www/htdocs_dungeon/app /var/www/htdocs_dungeon/app/server
install -d -m 0711 -o root -g root /var/lib/dungeon
install -d -m 700 -o dungeon -g dungeon /var/lib/dungeon/private
install -d -m 2750 -o dungeon -g www-data /var/lib/dungeon/play
install -m 640 -o markus -g dungeon server/*.php server/consent.html /var/www/htdocs_dungeon/app/server/
install -m 640 -o markus -g dungeon index.html history-recovery.js project-session.js player-runtime.js browser-storage.js favicon* apple-touch-icon.png og-dungeon.jpg bluesky-dungeon-lab.schema.json /var/www/htdocs_dungeon/app/
printf '%s\n' "<?php require '/var/www/htdocs_dungeon/app/server/index.php';" > /var/www/htdocs_dungeon/www/index.php
chmod 644 /var/www/htdocs_dungeon/www/index.php
dbpass=$(openssl rand -hex 32)
secret=$(openssl rand -hex 32)
password=$(openssl rand -hex 18)
hash=$(printf '%s' "$password" | php -r 'echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT);')
mariadb --defaults-file=/etc/mysql/debian.cnf --protocol=socket <<SQL
CREATE DATABASE dungeon CHARACTER SET utf8mb4 COLLATE utf8mb4_bin;
CREATE USER 'dungeon_lab'@'localhost' IDENTIFIED BY '$dbpass';
GRANT SELECT, INSERT, UPDATE, DELETE ON dungeon.* TO 'dungeon_lab'@'localhost';
SQL
mariadb --defaults-file=/etc/mysql/debian.cnf --protocol=socket dungeon < server/schema.sql
cat > /etc/dungeon/config.php <<PHP
<?php
return [
  'origin'=>'https://dungeon.marsrakete.de',
  'dsn'=>'mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=dungeon;charset=utf8mb4',
  'dbUser'=>'dungeon_lab', 'dbPassword'=>'$dbpass',
  'private'=>'/var/lib/dungeon/private', 'public'=>'/var/lib/dungeon/play',
  'user'=>'markus', 'passwordHash'=>'$hash', 'secret'=>'$secret',
  'redirect'=>'https://chatgpt.com/connector_platform_oauth_redirect'
];
PHP
chown root:dungeon /etc/dungeon/config.php
chmod 640 /etc/dungeon/config.php
printf 'Editor markus: %s\nClient dungeon-chatgpt: %s\n' "$password" "$secret" > /etc/dungeon/zugang.txt
chmod 600 /etc/dungeon/zugang.txt
install -m 600 -o dungeon -g dungeon Spielgeschichten/0713-Kurzfassung.json /var/lib/dungeon/private/import.json
cd /var/www/htdocs_dungeon
runuser -u dungeon -- php -d memory_limit=512M app/server/setup.php /etc/dungeon/config.php /var/lib/dungeon/private/import.json
runuser -u dungeon -- php app/server/migrate-releases.php /etc/dungeon/config.php
cd - >/dev/null
install -m 644 deploy/pool.conf /etc/php/8.4/fpm/pool.d/dungeon.conf
install -d -m 0750 -o root -g adm /var/log/apache2/dungeon
install -m 644 deploy/dungeon.conf /etc/apache2/sites-available/dungeon.conf
php-fpm8.4 -t
systemctl reload php8.4-fpm
a2ensite dungeon
apache2ctl configtest
systemctl reload apache2
certbot certonly --webroot -w /var/www/htdocs_dungeon/www -d dungeon.marsrakete.de
apache2ctl configtest
systemctl reload apache2
echo 'Zugang lokal als root aus /etc/dungeon/zugang.txt übernehmen.'
