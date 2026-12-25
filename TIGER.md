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
2. Unter **Projekt → Projekt öffnen** eine Geschichte auswählen. Die Kartenübersicht zeigt Szenenzahl, Revision, Erstellungs- und Änderungszeit, HTML-Veröffentlichung und gespeicherte Bluesky-Historie samt letztem belegten Post. Unbekannte ältere Zeitstempel werden als „nicht erfasst“ gezeigt. **Neues Projekt** legt eine weitere Geschichte an.
3. Bearbeitungen werden nach einer kurzen Eingabepause automatisch gespeichert. Der Status steht im Kopfbereich. **Speichern** löst das Speichern sofort aus.
4. JSON-Import und JSON-Export dienen dem Austausch und der Sicherung. Voreingestellt ist **Neues JSON als neues Projekt laden**. Diese Option erzeugt eine eigene Projekt-ID, auch bei gleichem Titel oder identischem Inhalt. Ein bisheriger Versionskonflikt muss dafür nicht aufgelöst werden. Unter **Vorhandene Projekte erkennen** bleibt die bisherige Erkennung identischer Projekte verfügbar; bei gleichem Szenengraphen und abweichendem Inhalt wird dort ein Konflikt gemeldet. Zum Überschreiben zuerst das Zielprojekt öffnen, dann die JSON-Datei wählen und ausdrücklich **Aktuelles Projekt ersetzen** auswählen. Die Vorschau nennt Ziel, Titel und Szenenzahlen. Beim Ersetzen bleibt die Projekt-ID erhalten; Titel, Start, Szenen, Ausgänge und Medien kommen aus der Datei. Bekannte Bluesky-Historien werden beibehalten.
5. **Veröffentlichen → Spiel veröffentlichen** wartet die Speicherung ab und erzeugt nach Bestätigung eine öffentliche HTML-Fassung.
6. **Projekt → Aktuelles Projekt schließen** entfernt die aktuelle Projektkopie und ausschließlich diesem Projekt zugeordnete Medien aus diesem Browser. Abweichende Änderungen werden vorher zentral als Wiederherstellungsprojekt gesichert. Das zentrale Projekt und Veröffentlichungen bleiben erhalten. **Projekt → Projekt löschen** löscht nach ausdrücklicher Bestätigung den geöffneten zentralen Entwurf. Veröffentlichte Spiele, ihr Katalog, öffentliche Medien und Bluesky-Posts bleiben bestehen. Anschließend wird ein anderes vorhandenes Projekt geöffnet; bei leerer Liste kann ein neues Projekt angelegt oder JSON importiert werden. Lesekonten können weder ersetzen noch löschen.

Neue Projekte erhalten ab der Zeitstempelmigration Erstellungs- und Änderungszeiten. Vorhandene Projekte zeigen diese Felder als unbekannt, bis sie nach der Migration erstmals gespeichert werden. Die HTML-Zeit wird aus der veröffentlichten Datei gelesen; Bluesky-Zeitpunkte stammen aus belegten Posts der gespeicherten Historie.

Nach dem Update in der vorhandenen Root-Shell ausführen. Die Migration ist wiederholbar. Die App bleibt davor und danach kompatibel.

~~~bash
mariadb --defaults-file=/etc/mysql/debian.cnf --protocol=socket dungeon <<'SQL'
ALTER TABLE projects
  ADD COLUMN IF NOT EXISTS created_at DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS updated_at DATETIME NULL DEFAULT NULL;
SQL
~~~

Vor einem unabhängigen JSON-Import wird der bisherige Browserstand mit dem zugehörigen Serverstand verglichen. Identischer Inhalt erzeugt keine zusätzliche Sicherung; reine Medien-Cache-IDs zählen nicht als Änderung. Ein abweichender Stand wird zentral als normales eigenständiges Projekt mit dem Namen „Titel – Wiederherstellung vom … UTC“ gesichert und ist unter **Projekt → Projekt öffnen** erreichbar. Texte, Start, Ausgänge, Medien und Veröffentlichungshistorien bleiben darin erhalten. Das ursprüngliche Projekt wird nicht überschrieben; bereits vorhandene manuelle Browser-Wiederherstellungskopien bleiben unangetastet. Auch ein Browserstand mit gelöschter oder fehlender Quell-ID lässt sich so sichern.

Laufende Autosaves werden für diesen Wechsel abgewartet, weitere Schreibversuche bis zum Abschluss angehalten. Bei einem Sicherungs- oder Importfehler bleibt der bisherige Entwurf geöffnet; eine bereits angelegte zentrale Wiederherstellung bleibt erhalten. Erneute Versuche verwenden eine unveränderte Sicherung desselben Kontos wieder, anstatt weitere Kopien anzulegen. Im JSON dokumentiert `recoveryOf` Quell-ID, Originaltitel, Sicherungszeit und Inhaltsfingerprint. Weiterbearbeitete Wiederherstellungsprojekte gelten nicht mehr als unveränderte Sicherung. Diese Funktion benötigt keine Datenbankmigration. Aus dem Konfliktdialog führt **Neues JSON als neues Projekt laden** direkt zur Dateiauswahl.

Vor Ersetzen und Löschen legt der Server unter `/var/lib/dungeon/private/project-backups/` eine Sicherung mit Projekt-ID, Revision, vollständigem Projekt, Operation und Zeitstempel an. Die Medien bleiben als private Dateien erhalten; die Sicherung enthält deren Dateinamen. Beide Aktionen prüfen die in der Vorschau festgehaltene Revision. Bei veraltetem Stand oder fehlgeschlagener Sicherung wird die Datenbankänderung zurückgenommen. Eine veraltete Bearbeitung auf einem anderen Gerät kann ein gelöschtes Projekt nicht automatisch wieder anlegen. Noch nicht gespeicherte Browseränderungen bleiben zur ausdrücklichen Übernahme als eigenes Projekt erhalten.

Zusätzlich hält der ausführende Browser den vorherigen Stand über **Projekt → Wiederherstellungskopie herunterladen** als JSON zum erneuten Import bereit. Serverseitige Sicherungen werden zusammen mit dem privaten Medienverzeichnis gesichert und nicht automatisch bereinigt. Für einen vollständigen JSON-Export einer Serversicherung kann Root den folgenden Befehl verwenden; den letzten Eingabepfad durch die konkrete Sicherungsdatei ersetzen. Die Ausgabedatei ist privat, enthält Mediendaten und kann anschließend über den normalen JSON-Import wiederhergestellt werden. Beim Wiederherstellen eines gelöschten Entwurfs entsteht eine neue Projekt-ID; bestehende öffentliche Spielversionen bleiben eigenständig.

~~~bash
runuser -u dungeon -- php -r 'require "/var/www/htdocs_dungeon/app/server/projects.php"; $config=require "/etc/dungeon/config.php"; $backup=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR); $story=$backup["project"]; convertStory($story,$config["private"],true); echo encode($story);' /var/lib/dungeon/private/project-backups/DATEINAME.json > /root/dungeon-wiederherstellung.json
~~~

Bei Verbindungsfehlern bleiben Änderungen als Wiederherstellungskopie im Browser erhalten, soweit dessen Speicher verfügbar ist. Beim Neuladen werden sie angeboten. Ein Versionskonflikt stoppt weitere automatische Schreibversuche. Der Prüfbereich bietet JSON-Sicherung, Übernahme als eigenes Projekt und Laden des Serverstands. Beim Laden des Serverstands bleibt die verworfene Bearbeitung zusätzlich als herunterladbare Wiederherstellungskopie erhalten.

Solange keine eigenen Änderungen ausstehen, übernimmt der Editor neuere Serverstände beim Fensterfokus und bei einer Prüfung alle 30 Sekunden im sichtbaren Fenster. Die statisch gehostete Variante verwendet weiterhin ihren Browserspeicher. Auf gemeinsam genutzten Geräten separate Browserprofile verwenden.

Unter **Konto → Browser-Speicher prüfen** zeigt der Editor die geschätzte Belegung des aktuellen Kontos sowie die Anzahl verwaister älterer Medien. Die Prüfung löscht nichts. **Sichere Altlasten bereinigen** prüft die Referenzen erneut und entfernt nur unreferenzierte ältere Mediendateien aus der kontobezogenen IndexedDB. Neue Uploads bleiben mindestens fünf Minuten geschützt. Eine saubere Projektkopie im `localStorage` wird nur nach serverseitiger Bestätigung und bei unverändertem lokalen Stand entfernt und anschließend kompakt erneuert. Nicht gespeicherte Änderungen, die vorherige Wiederherstellungskopie, Bluesky-Historien, Kontoeinstellungen, Zugangsdaten und andere Konten werden nicht gelöscht. Nicht lesbare lokale JSON-Daten verhindern vorsichtshalber jede Medienlöschung. Während der Bereinigung sind Projekteingaben gesperrt; Browsersperren koordinieren unterstützende Browser-Tabs.

Die ausklappbare Medienliste nennt für jede Datei ID, Größe, Art, bekannten Bildtitel/Künstler und Raum. Gruppen zeigen die über gespeicherte Referenzen belegte Projektzuordnung. Schutzgründe werden getrennt ausgewiesen: aktuell geöffnetes Projekt, gespeicherte Projektkopie, nicht gespeicherte Änderungen, vorherige Wiederherstellungskopie oder Bluesky-Plan/-Historie. Dateien ohne Referenz können wegen ihres Cache-Zeitpunkts vorübergehend geschützt sein; „0 ältere, nicht referenzierte Medien“ allein bedeutet deshalb nicht, dass alle Dateien noch referenziert sind. Ab jetzt gespeicherte Cache-Dateien behalten zusätzlich ihre letzte Projekt-/Raumzuordnung. Solche Hinweise sind als „Zuletzt zugeordnet“ markiert; bei älteren Dateien ohne Referenzen und Metadaten steht ausdrücklich „Projektzuordnung nicht mehr vorhanden“. Es werden keine Projektzugehörigkeiten aus der bloßen Dateianzahl geraten.

Ein lesender Serverindex gleicht zusätzlich die Medien-IDs des Caches mit den zugänglichen zentralen Projekten ab. Dadurch können ältere Galerie- und Videodateien auch ohne lokale Zuordnungsmetadaten als „Zentrales Projekt“ erkannt werden. Der Index enthält nur IDs und Beschriftungen, keine Bild- oder Videodaten. Diese Zuordnung ist kein lokaler Schutzgrund und verhindert das Bereinigen einer andernfalls verwaisten Datei nicht. Bei fehlender Verbindung bleiben die lokalen Schutzregeln wirksam; unbekannte Zuordnungen werden nicht geraten.

Auch Einzelbilddaten werden aus neuen Browserkopien nach IndexedDB ausgelagert; im `localStorage` bleiben Medienreferenzen statt Base64-Bildern. Vorhandene inline gespeicherte Kopien bleiben lesbar. Ein Fehler der Browserablage darf das Öffnen eines zentralen Serverstands nicht verhindern. Ein dauerhaft sichtbarer Hinweis meldet dann, dass die lokale Wiederherstellungskopie fehlt; das zentrale Speichern bleibt möglich. Bei Offline-Arbeit ohne lokale Kopie zusätzlich JSON sichern. Die Prüfung im Editor ist nötig, um die tatsächliche Belegung des jeweiligen Benutzerbrowsers zu sehen; eine Serverprüfung kann diese Browserdaten nicht auslesen.

## Öffentliche Spiele und Icons

Die Übersicht liegt unter https://dungeon.marsrakete.de/spielen/. Lesbare Spieladressen werden beim ersten Veröffentlichen aus dem Titel gebildet und bleiben bei späteren Titeländerungen stabil. Gleiche Titel erhalten die Zusätze -2, -3 und so weiter. Die alten /play/-Adressen liefern HTTP 404.

Der private Veröffentlichungskatalog liegt in /var/lib/dungeon/private/releases.json. Die erzeugte Übersicht liegt unter /var/lib/dungeon/play/catalog.html, lesbare HTML-Fassungen unter /var/lib/dungeon/play/named/ und öffentliche Medien unter /var/lib/dungeon/play/media/. Apache liefert die vorgesehenen öffentlichen Dateien über AliasMatch aus.

Änderungen an einem Entwurf erscheinen erst nach erneuter Veröffentlichung im öffentlichen Spiel. Früher veröffentlichte Mediendateien bleiben unter ihrer bisherigen URL abrufbar. Beim Zurückziehen sind gemeinsam verwendete Medien zu berücksichtigen.

Neu erzeugte gehostete Spielversionen und eigenständige HTML-Downloads verwenden die gemeinsame Ansicht aus `player-runtime.js`. Galerieräume zeigen ein blätterbares Karussell mit genau einem Kunstwerk, Titel, Künstler und vollständig sichtbarer Bildbeschreibung. Die Beschreibung ist standardmäßig geöffnet und kann eingeklappt werden. Vor/Zurück-Tasten, Pfeiltasten, Pos1/Ende und horizontales Wischen bedienen die Bilder; Szenentext und Entscheidungen bleiben außerhalb des Karussells. Einzelbilder und Videos erhalten ebenfalls eine sichtbare Beschreibung.

Hochformatbilder bleiben vollständig sichtbar, mit begrenzter Bildhöhe und Vergrößerung per Klick. Die vergrößerte Ansicht zeigt Bild, Beschriftung und Beschreibung und lässt sich mit „Schließen“ oder Escape schließen. Auf schmalen Bildschirmen folgen Text und Entscheidungen unter dem Medienbereich. Die HTML-Downloads enthalten dieselbe Ansicht einschließlich Stilen und Skript vollständig und benötigen keine nachgeladenen Spieldateien.

Bestehende veröffentlichte HTML-Dateien werden bei einem App-Update nicht umgebaut. Zum Übernehmen dieser Ansicht die gewünschte Fassung zurückziehen und den Entwurf erneut veröffentlichen; einen bestehenden HTML-Download erneut erzeugen. Das JSON-Projektformat und die ursprünglichen Mediendaten bleiben unverändert.

Unter **Veröffentlichen → Spielversionen verwalten** lassen sich öffentliche HTML-Fassungen nach ausdrücklicher Bestätigung zurückziehen. Die Liste enthält auch Veröffentlichungen ohne vorhandenen Entwurf. Nach dem Zurückziehen liefern die Spiel-URL und ihre `index.html` HTTP 404; der Eintrag verschwindet aus der öffentlichen Übersicht. Entwürfe, Bluesky-Posts und Mediendateien werden dabei nicht verändert. Lesekonten können keine Veröffentlichung zurückziehen.

Der Server prüft den angezeigten Veröffentlichungsstand unter derselben Sperre wie beim Veröffentlichen. Eine zwischenzeitlich geänderte HTML-Fassung erzeugt einen Versionskonflikt; im Dialog „Liste neu laden“ wählen und die aktuelle Fassung prüfen. Vor dem Entfernen werden beide HTML-Snapshots und die Katalogdaten der Veröffentlichung privat unter `/var/lib/dungeon/private/release-backups/` gesichert. `snapshot-0.html` ist die lesbare Spielseite, `snapshot-1.html` die interne Snapshot-Datei, soweit vorhanden. Diese Sicherungen gehören zum Backup und werden nicht automatisch bereinigt.

Der private Katalog behält einen als zurückgezogen markierten Eintrag, um den URL-Namen zu reservieren. Ein anderes Projekt erhält diesen Namen nicht. Eine erneute Veröffentlichung desselben Entwurfs aktiviert seine bisherige URL wieder. Das Zurückziehen erfordert keine Änderung an Apache und keine Datenbankmigration.

SVG-Favicon, PNG-Favicon, favicon.ico und Apple-Touch-Icon sind ohne Anmeldung abrufbar. Login, Kontoseiten und OAuth-Freigabe enthalten Icon-Verweise. Die Sicherheitsrichtlinie erlaubt Bilder vom eigenen Host.

Auch /og-dungeon.jpg ist als fest zugeordnete öffentliche Bilddatei ohne Anmeldung abrufbar. Das Bild hat 1200 × 630 Pixel. Die auf Tiger ausgelieferte Editorseite verwendet Tiger-Adressen in ihren Open-Graph-Verweisen. Die statische GitHub-Pages-Fassung behält die dortigen Bildadressen.

Übersicht und sämtliche Geschichten verwenden dasselbe nachtblaue Vorschaubild mit Dungeon-Logo, „Deine Entscheidung. Deine Geschichte.“ und verzweigten Räumen. Die editierbare Vorlage liegt unter `assets/og-dungeon.svg`. `node scripts/build-og.cjs` rendert daraus `og-dungeon.jpg` und aktualisiert Bildversion und ALT-Text im statischen Editor. Benötigt werden Node.js, `@resvg/resvg-js`, `sharp` und die Schrift Segoe UI (für den vorgesehenen Satz); bei einer vorhandenen Modulinstallation kann `NODE_PATH` gesetzt werden. Die Schrift sollte beim erneuten Bauen verfügbar sein, um das Layout beizubehalten.

Die gemeinsame Bild-URL trägt eine Versionskennung aus dem SHA-256 des JPEGs. Server-Metadaten ermitteln sie aus der tatsächlich installierten Datei. OG- und Twitter-Titel, Beschreibung und kanonische URL passen zur jeweiligen Seite; ein gemeinsames Bild erzeugt keine separaten Szenenvorschaubilder. Nach einem Bildwechsel werden mit `server/refresh-social.php` ausschließlich die Metadaten bestehender öffentlicher Fassungen aktualisiert, ohne Entwürfe neu zu veröffentlichen. Die vorherigen HTML-Dateien werden privat gesichert. Neu geteilte Links verwenden danach die neue Bild-URL; bereits von externen Diensten gespeicherte Vorschauen können deren erneuten Abruf benötigen.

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

Apache schreibt für Dungeon Lab auf HTTP und HTTPS nach `/var/log/apache2/dungeon/access.log` und `/var/log/apache2/dungeon/error.log`. Das Verzeichnis gehört `root:adm` mit Modus `0750`; markus kann die Logs über seine Mitgliedschaft in `adm` lesen. Auf Tiger erfasst die vorhandene Regel `/var/log/apache2/*/*.log` diese Dateien täglich mit 14 Rotationen, Komprimierung und Dateirechten `0640 root:adm`. Eine eigene Logrotate-Regel ist dort nicht erforderlich.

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

`php tests/project-lifecycle.php` prüft Ersetzen und Löschen einschließlich Server-Sicherungen, Medien, Historien, Versionskonflikten, Rollback bei Sicherungsfehlern und unveränderten Veröffentlichungen. Die Browser-Abnahme deckt außerdem Importvorschau, explizite Löschbestätigung, Rollen, konkurrierende Geräte, Browser-Wiederherstellung und eine leere Projektliste ab.

`php tests/releases.php` prüft das Zurückziehen mit Konflikterkennung, Sicherung, gemeinsamen Medien, unveränderten Entwürfen, reservierten URLs, Wiederveröffentlichung und fehlendem Entwurf. `node tests/acceptance.cjs --lifecycle-only` prüft die Projektverwaltung und das Zurückziehen mit Bestätigung und HTTP 404 im isolierten lokalen Browser.

`node tests/player.cjs` prüft alle 60 Kunstwerke aus `Schloss-der-Kuenste.json` in einer lokal gehosteten Fassung und als Offline-HTML. Enthalten sind Titel/Künstler/ALT-Text, Tastatursteuerung, sichtbare Einzelbildbeschreibung, Vergrößerung und Fokusrückgabe, echte Touch-Wischgesten, begrenzte Hochformatdarstellung sowie Layout und Screenshots bei Desktop- und Handybreite. Voraussetzung sind dieselben lokalen Browser- und PHP-Werkzeuge wie bei der übrigen Abnahme. Testdaten und Screenshots liegen im ausgegebenen temporären Ordner.

`node tests/acceptance.cjs --storage-only` simuliert volle lokale Ablagen und IndexedDB-Schreibfehler und prüft das zentrale Öffnen/Speichern, kompakte Einzelbilder, konservative Bereinigung, Schutz neuer Uploads und anderer Konten sowie die Wiederherstellung nicht gespeicherter Änderungen nach Reload.

`php tests/recovery.php` prüft Inhaltsvergleich, zentrale Wiederherstellung, Medien/Ausgänge, gelöschte Quellen und Wiederholungen. `node tests/acceptance.cjs --import-only` prüft den unabhängigen JSON-Import direkt aus einem ungelösten Konflikt, eigene Projekt-IDs, unveränderte Quellfassung, Sicherung von Historien/Medien sowie Wiederholung nach Netzfehler und Import bei voller Browserablage. `node tests/project-session.cjs` prüft außerdem das Anhalten laufender Schreibzugriffe beim Projektwechsel.

Der Speichertest prüft außerdem dateigenaue Herkunft, Schutzgründe sowie unbekannte und letzte Zuordnungen. Der Museumstest wechselt auf ein anderes Projekt, entfernt die neuen Cache-Metadaten zur Simulation älterer Browserdaten und ordnet die weiterhin vorhandenen 60 Museumsbilder über den zentralen Medien-ID-Index zu.

`node tests/oauth.cjs` prüft den vollständigen lokalen OAuth-Ablauf mit einer isolierten Datenbank und einem frischen Edge-Profil. Der ChatGPT-Callback wird lokal abgefangen; der Test sendet keine Codes an ChatGPT. Geprüft werden der echte Klick auf „Zugriff erlauben“, die Browsernavigation zum Callback, `state` mit Sonderzeichen, `iss`, exakte Redirect-Zulassung, CSRF, PKCE, Code-Wiederverwendung und ein authentifizierter MCP-Aufruf. Eine erfolgreiche lokale Prüfung ersetzt nicht die Verbindung aus der tatsächlichen ChatGPT-Sitzung.
