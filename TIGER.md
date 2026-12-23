# Dungeon Lab auf Tiger

## Verzeichnisse und Rechte

| Pfad | Inhalt und Zugriff |
| --- | --- |
| /var/www/htdocs_dungeon/app | Editor und PHP-Code, Eigentümer markus, Gruppe dungeon |
| /var/www/htdocs_dungeon/www | Apache-DocumentRoot mit PHP-Einstieg und Certbot-Webroot |
| /var/lib/dungeon/private | Private Entwurfsmedien und Importdateien, Eigentümer dungeon |
| /var/lib/dungeon/play | Veröffentlichte Spiele und ihre Medien |
| /etc/dungeon | Konfiguration und Zugangsdaten, root:dungeon |

Die Anwendungsverzeichnisse tragen das setgid-Bit. Neue Dateien erben dadurch die Gruppe dungeon. markus kann den Anwendungscode aktualisieren. Er ist nicht Mitglied der Gruppe dungeon und kann /etc/dungeon/config.php direkt nicht lesen. Schreibzugriff auf PHP-Code ermöglicht über den Dungeon-Prozess jedoch auch den Zugriff auf Konfiguration und Anwendungsdaten.

Systemkonfiguration, Dienstverwaltung und administrative Datenbankmigrationen bleiben Root-Aufgaben. Auf Tiger wird kein sudo verwendet. Die App benötigt den Repository-Ordner deploy nicht zur Laufzeit. Abgeschlossene Update- und Umzugsskripte sind über die Git-Historie verfügbar.

## Betrieb

1. Unter https://dungeon.marsrakete.de/ anmelden. Das zuletzt geöffnete Projekt wird vom Server geladen. Ohne vorherige Auswahl wird das erste gespeicherte Projekt geöffnet.
2. Unter **Projekt → Projekt öffnen** eine Geschichte auswählen. Die Liste nennt Titel, Szenenzahl und eine kurze ID. **Neues Projekt** legt eine weitere Geschichte an.
3. Bearbeitungen werden nach einer kurzen Eingabepause automatisch gespeichert. Der Status steht im Kopfbereich. **Speichern** löst das Speichern sofort aus.
4. JSON-Import und JSON-Export dienen dem Austausch und der Sicherung. Identische importierte Projekte werden wiedererkannt. Bei gleichem Szenengraphen und abweichendem Inhalt wird ein Konflikt gemeldet.
5. **Veröffentlichen → Spiel veröffentlichen** wartet die Speicherung ab und erzeugt nach Bestätigung eine öffentliche HTML-Fassung.

Bei Verbindungsfehlern bleiben Änderungen als Wiederherstellungskopie im Browser erhalten, soweit dessen Speicher verfügbar ist. Beim Neuladen werden sie angeboten. Ein Versionskonflikt stoppt weitere automatische Schreibversuche. Der Prüfbereich bietet JSON-Sicherung, Übernahme als eigenes Projekt und Laden des Serverstands. Beim Laden des Serverstands bleibt die verworfene Bearbeitung zusätzlich als herunterladbare Wiederherstellungskopie erhalten.

Solange keine eigenen Änderungen ausstehen, übernimmt der Editor neuere Serverstände beim Fensterfokus und bei einer Prüfung alle 30 Sekunden im sichtbaren Fenster. Die statisch gehostete Variante verwendet weiterhin ihren Browserspeicher. Auf gemeinsam genutzten Geräten separate Browserprofile verwenden.

## Öffentliche Spiele und Icons

Die Übersicht liegt unter https://dungeon.marsrakete.de/spielen/. Lesbare Spieladressen werden beim ersten Veröffentlichen aus dem Titel gebildet und bleiben bei späteren Titeländerungen stabil. Gleiche Titel erhalten die Zusätze -2, -3 und so weiter. Die alten /play/-Adressen liefern HTTP 404.

Der private Veröffentlichungskatalog liegt in /var/lib/dungeon/private/releases.json. Die erzeugte Übersicht liegt unter /var/lib/dungeon/play/catalog.html, lesbare HTML-Fassungen unter /var/lib/dungeon/play/named/ und öffentliche Medien unter /var/lib/dungeon/play/media/. Apache liefert die vorgesehenen öffentlichen Dateien über AliasMatch aus.

Änderungen an einem Entwurf erscheinen erst nach erneuter Veröffentlichung im öffentlichen Spiel. Früher veröffentlichte Mediendateien bleiben unter ihrer bisherigen URL abrufbar. Beim Zurückziehen sind gemeinsam verwendete Medien zu berücksichtigen.

SVG-Favicon, PNG-Favicon, favicon.ico und Apple-Touch-Icon sind ohne Anmeldung abrufbar. Login, Kontoseiten und OAuth-Freigabe enthalten Icon-Verweise. Die Sicherheitsrichtlinie erlaubt Bilder vom eigenen Host.

Auch /og-dungeon.jpg ist als fest zugeordnete öffentliche Bilddatei ohne Anmeldung abrufbar. Das Bild hat 1200 × 630 Pixel. Die auf Tiger ausgelieferte Editorseite verwendet Tiger-Adressen in ihren Open-Graph-Verweisen. Die statische GitHub-Pages-Fassung behält die dortigen Bildadressen.

Übersicht und Spielveröffentlichungen enthalten Open-Graph- und Twitter-Metadaten mit Titel, kanonischer öffentlicher Adresse und dem gemeinsamen Vorschaubild. server/social.php und die Vorlage server/social-meta.php erzeugen diese Angaben. server/refresh-social.php kann sie bei vorhandenen öffentlichen HTML-Fassungen ergänzen, ohne Entwürfe neu zu veröffentlichen. Die vorherigen Dateien werden dabei unter /var/lib/dungeon/private/social-backup-* gesichert. Das Werkzeug läuft als CLI oder über eine ausdrücklich gesetzte lokale Wartungsvariable im PHP-FPM-Pool. Es ist kein öffentlicher API-Endpunkt.

## Konten und Sitzungen

Unter **Konto → Benutzerverwaltung** können Administratoren Konten anlegen, Anzeigenamen, optionale E-Mail-Adresse und Rolle ändern, Konten sperren oder wieder aktivieren und vorläufige Passwörter vergeben. Es wird keine E-Mail versendet. Beim ersten Anmelden muss ein vorläufiges Passwort geändert werden. Persönliche Passwortwechsel erfolgen über **Mein Konto**.

| Rolle | Rechte |
| --- | --- |
| Lesen | Projekte ansehen, ausprobieren und exportieren |
| Bearbeiten | Zusätzlich Projekte bearbeiten, veröffentlichen und MCP verbinden |
| Administration | Zusätzlich Konten verwalten |

Die Sitzung endet nach einer Stunde ohne authentifizierte Serveranfrage oder spätestens nach zwölf Stunden. Der Server speichert nur den Hash der Sitzungskennung. Das Cookie ist auf HTTPS und den eigenen Host beschränkt und für JavaScript gesperrt. Abmelden beendet die aktuelle Browsersitzung. Passwortwechsel, Passwortreset, Sperre und Rollenwechsel entziehen alle Sitzungen sowie MCP-Freigaben des Kontos.

## Importe und Bluesky-Historie

Die Projektdateien liegen unter Spielgeschichten. Die beiden 07:13-Fassungen besitzen denselben Titel und unterschiedliche Szenengraphen. Sie bleiben getrennte Projekte. Historien werden nach Bluesky-Konto und Veröffentlichungsbeleg zusammengeführt und bei Szenenänderungen erhalten.

Das CLI-Werkzeug erwartet Konfiguration und JSON-Datei oder Verzeichnis. Ohne --apply prüft es nur. Der ausführende Prozess benötigt Zugriff auf Konfiguration, Datenbank und private Medien. Beispiel in der Root-Shell für ein privat abgelegtes Backup.

~~~bash
runuser -u dungeon -- php -d memory_limit=512M /var/www/htdocs_dungeon/app/server/import-projects.php /etc/dungeon/config.php /var/lib/dungeon/private/backup.json
~~~

Nach Prüfung denselben Aufruf mit --apply wiederholen. Neue Projekte werden einzeln gespeichert. Bei einem Fehler in einem späteren Projekt bleiben zuvor erfolgreich importierte Projekte bestehen.

Unter **Veröffentlichen → Bluesky-Historie wiederherstellen** verwendet der Editor die vorhandene Kontosuche. Sie liest bis zu 5000 öffentliche Kontoposts und vergleicht Szenentexte und Ausgangsverknüpfungen mit den Projekten. Karten und Werkverzeichnisse werden berücksichtigt. Die Vorschau zeigt fehlende Links, abweichende Texte, mögliche Projekte und die öffentlichen Postlinks. Für alte Geschichten ohne Startmarkierung lässt sich ein Startpost-Link angeben.

Die Speicherung erfordert Bearbeitungsrechte, eine ausdrückliche Bestätigung pro Gruppe und den aktuellen Projektversionsstand. Ein Konflikt verlangt erneutes Einlesen. Manuell zugeordnete oder unvollständige Veröffentlichungen werden nicht als vollständig markiert. Bestehende Belege und Löschmarkierungen bleiben erhalten. Die Wiederherstellung sendet oder löscht keine Bluesky-Posts.

Die bereits verwendeten Momentaufnahmen liegen in bluesky-history-reimport.json und himmelskarten-korrektur.json. Ihre CLI-Werkzeuge unter server bleiben für Prüfung und Wiederholung erhalten.

## Erstinstallation als Root

deploy enthält die aktuelle Erstinstallation, die Apache-Site und den PHP-FPM-Pool. Das Installationsskript ist ausschließlich für einen neuen, noch nicht eingerichteten Standort gedacht. Die laufende Installation wird damit nicht aktualisiert.

Benötigt werden der vorhandene Benutzer markus, Apache mit ssl, rewrite, headers, proxy_fcgi und authz_core, PHP 8.4 CLI und FPM mit pdo_mysql, MariaDB per lokalem Socket, openssl und certbot. Der Host dungeon.marsrakete.de muss über A und gegebenenfalls AAAA auf Tiger zeigen. Port 80 und 443 müssen erreichbar sein.

Bei einem anderen Host die Vorkommen in deploy/dungeon.conf und deploy/install.sh vor dem Start anpassen. Das Skript richtet die Datenbank dungeon, den Datenbankbenutzer dungeon_lab@localhost mit Rechten nur für diese Datenbank, den Systembenutzer dungeon und einen eigenen FPM-Pool ein. Vorher in der Root-Shell prüfen, dass Namen und Zielpfade frei sind.

Ein aktuelles Repository-Checkout nach Tiger übertragen und dessen Revision beziehungsweise Paket-Prüfsumme überprüfen. Anschließend im Repository-Stamm als Root ausführen.

~~~bash
bash -n deploy/install.sh
cat deploy/install.sh deploy/dungeon.conf deploy/pool.conf
bash deploy/install.sh
cat /etc/dungeon/zugang.txt
~~~

Die Zugangsdaten nur lokal in einen Passwortmanager übernehmen. Das Startpasswort für den Editor und das OAuth-Client-Secret sind verschiedene Zugangsdaten. Die Klartextkopie nach sicherer Übernahme aus der Root-Ablage entfernen.

Die Erstinstallation importiert die Kurzfassung einschließlich ihrer Medien und legt eine leere öffentliche Übersicht an. Eine öffentliche Spielversion entsteht erst im Editor. Weitere Geschichten können anschließend über JSON-Import oder das CLI übernommen werden.

## Kontrolle und Sicherung

Als Root sind die folgenden Prüfungen möglich.

~~~bash
apache2ctl configtest
systemctl is-active php8.4-fpm mariadb apache2
mariadb --defaults-file=/etc/mysql/debian.cnf --protocol=socket dungeon -e 'SELECT id,title,revision FROM projects'
~~~

Die folgenden HTTP-Prüfungen kann markus ausführen.

~~~bash
curl -sSL -o /dev/null -w '%{http_code} %{url_effective}\n' https://dungeon.marsrakete.de/
curl -i https://dungeon.marsrakete.de/mcp
curl -fsS https://dungeon.marsrakete.de/.well-known/oauth-protected-resource/mcp
curl -fsS https://dungeon.marsrakete.de/.well-known/oauth-authorization-server
curl -I https://dungeon.marsrakete.de/favicon.svg
curl -I https://dungeon.marsrakete.de/spielen/
~~~

Erwartet werden HTTP 200 auf /login nach Weiterleitung, HTTP 401 mit Bearer-Challenge für MCP ohne Zugang und zwei JSON-Metadatendokumente. Icons und Spielübersicht sind öffentlich erreichbar. Eine veröffentlichte Geschichte in einem privaten Browserfenster prüfen.

Ein vollständiges Backup umfasst den MariaDB-Dump, /var/lib/dungeon, Anwendung, Apache- und Pool-Konfiguration sowie /etc/dungeon verschlüsselt. Die Aufnahme in das bestehende Tiger-Backup ist separat zu prüfen.

Für Zertifikatserneuerungen den vorhandenen Certbot-Zeitplan verwenden und das Neuladen von Apache nach Erneuerung sicherstellen. Der Webroot ist /var/www/htdocs_dungeon/www.

## Privates ChatGPT-Plugin

Quellen und Verbindungsanleitung stehen unter chatgpt-plugin. Das private Plugin ist angelegt. Seine Erstellung ist noch kein Nachweis einer erfolgreich verbundenen ChatGPT-Sitzung.

| Einstellung | Wert |
| --- | --- |
| MCP-Endpunkt | https://dungeon.marsrakete.de/mcp |
| Transport | Streamable HTTP mit JSON-Antworten |
| Client-ID | dungeon-chatgpt |
| Scope | dungeon |
| Voreingestellter Redirect | https://chatgpt.com/connector_platform_oauth_redirect |

Der exakte Redirect aus der Verbindungsverwaltung muss zum Eintrag redirect in /etc/dungeon/config.php passen. Das Client-Secret ausschließlich in der Verbindungsverwaltung hinterlegen. Keine Zugangsdaten von Vogelgezwitscher verwenden.

Der Server unterstützt Authorization Code mit PKCE S256, Access-Tokens für eine Stunde und rotierende Refresh-Tokens für 30 Tage. Discovery erfolgt unter /.well-known/oauth-authorization-server und /.well-known/oauth-protected-resource/mcp. Bei der Freigabe mit dem Editorzugang anmelden und bestätigen.

Die Freigabeseite erlaubt in ihrer Content Security Policy unter `form-action` neben `'self'` die konfigurierte Callback-URL. Chromium prüft diese Richtlinie auch beim Redirect nach dem Formular-POST. Mit ausschließlich `'self'` bleibt der Browser trotz erfolgreichem HTTP 303 auf der Freigabeseite. Die Prüfung von `redirect_uri` bleibt ein exakter Vergleich ohne Wildcards. Die Antwort enthält `code`, den unveränderten `state` und `iss` entsprechend dem Discovery-Issuer.

| Werkzeug | Eingabe | Ergebnis |
| --- | --- | --- |
| list_projects | {} | ID, Titel, Revision und Szenenzahl |
| read_project | id | Revision und Szenengraph mit Medienmetadaten und Dateinamen |
| update_scene | id, revision, sceneId, changes | Neue Revision oder Versionskonflikt |

Vor einer Änderung das Projekt frisch lesen. Für Textkorrekturen nur changes.text senden. exits ersetzt die vollständige Ausgangsliste und erfordert einen entsprechenden Auftrag. Bei einem Konflikt neu lesen und Änderungen mit dem Autor abstimmen. Medien und Veröffentlichung bleiben im Editor.

Zum Entziehen aller Freigaben als Root in MariaDB DELETE FROM dungeon.lab_grants ausführen. Bei kompromittiertem Secret zusätzlich das Secret rotieren.

## Tests

Für die Browser-Abnahme werden Node.js, Playwright, Microsoft Edge und PHP mit pdo_sqlite benötigt. Im Projektstamm mit installiertem Playwright node tests/acceptance.cjs ausführen. Alternativ NODE_PATH auf eine vorhandene node_modules-Installation setzen.

Die Tests verwenden isolierte Profile und lokale Testserver. Externe Browseranfragen werden gesperrt oder mit Testantworten beantwortet. Es werden keine echten Bluesky-Posts angelegt. MariaDB, Apache und die tatsächliche ChatGPT-Verbindung benötigen eine eigene Live-Abnahme.

Weitere gezielte Prüfungen sind node tests/project-session.cjs, node tests/history-recovery.cjs und node tests/favicon.cjs. Unter Debian prüft python3 tests/apache-play.py die Apache-Zuordnung mit temporären Testdaten. Die PHP-Tests unter tests prüfen Importe, Historienübernahme, Textkorrekturen und die Veröffentlichung mit SQLite.

`node tests/oauth.cjs` prüft den vollständigen lokalen OAuth-Ablauf mit einer isolierten Datenbank und einem frischen Edge-Profil. Der ChatGPT-Callback wird lokal abgefangen; der Test sendet keine Codes an ChatGPT. Geprüft werden der echte Klick auf „Zugriff erlauben“, die Browsernavigation zum Callback, `state` mit Sonderzeichen, `iss`, exakte Redirect-Zulassung, CSRF, PKCE, Code-Wiederverwendung und ein authentifizierter MCP-Aufruf. Eine erfolgreiche lokale Prüfung ersetzt nicht die Verbindung aus der tatsächlichen ChatGPT-Sitzung.
