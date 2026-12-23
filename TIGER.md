# Dungeon Lab auf Tiger

## Aktuelle Deployment-Rechte

markus ist Eigentümer von /var/www/htdocs_dungeon/app und dessen Anwendungsdateien. Die Verzeichnisse tragen das setgid-Bit, sodass neue Dateien die Gruppe dungeon erben. Eine temporäre Schreibprobe mit sofortiger Entfernung und die Gruppenvererbung wurden per SSH geprüft. markus wurde nicht der Gruppe dungeon hinzugefügt. /etc/dungeon/config.php bleibt direkt für markus unlesbar.

Anwendungsdateien können künftig als markus aktualisiert werden. Die früheren Root-Installationsskripte dokumentieren die bisherigen Einrichtungsschritte. Es gibt keinen zusätzlichen privilegierten Deployment-Dienst und keine sudo-Freigabe. Systemkonfiguration, Dienstverwaltung und administrative Datenbankmigrationen bleiben Root-Aufgaben. Schreibzugriff auf PHP-Code ermöglicht über den Dungeon-Prozess auch den Zugriff auf Konfiguration und Anwendungsdaten.

Die Favicon-Korrektur ist bereits live. SVG, PNG, ICO und Touch-Icon wurden ohne Anmeldung mit HTTP 200 und den passenden Inhaltstypen geprüft.

## Favicon auf Website und Login-Seite

Die Favicon-Dateien werden vor der Anmeldung als öffentliche, fest zugeordnete Ressourcen ausgeliefert. Zusätzlich gibt es /favicon.ico für automatische Browserabrufe. Login, Kontoseiten und OAuth-Freigabe enthalten Icon-Verweise. Die Sicherheitsrichtlinie dieser Seiten erlaubt Bilder vom eigenen Host. Icon-URLs tragen eine Versionskennung, damit frühere fehlgeschlagene Abrufe nicht weiterverwendet werden.

```bash
cd "$(mktemp -d /root/dungeon-favicon.XXXXXXXX)" &&
install -m 600 /home/markus/dungeon-lab-0713/dungeon-favicon-v15.tar.gz lab.tar.gz &&
echo 'f4c80adc3f66c6e24c8860f960562e3709aa6e8ffdeb39bcf3df0961a19fd30a  lab.tar.gz' | sha256sum -c - &&
tar xzf lab.tar.gz &&
bash deploy/update-favicon.sh
```

Das Skript sichert die Anwendung, aktualisiert die betroffenen Dateien und lädt PHP-FPM neu. Es prüft alle vier öffentlichen Icon-Adressen auf HTTP 200. Apache und Datenbank benötigen keine Anpassung. Bestehende öffentliche HTML-Fassungen werden nicht neu erzeugt und können das öffentliche /favicon.ico nutzen. Neu veröffentlichte Fassungen enthalten außerdem explizite Icon-Verweise.

Der lokale Test tests/favicon.cjs prüft die Bilddaten, HTTP-Typen, GET und HEAD, die Login-Verweise samt Sicherheitsrichtlinie und den weiterhin geschützten Zugriff auf Editor, API und MCP.

## Automatische Projektspeicherung aktivieren

Dieses Update vereinheitlicht die Arbeit auf Tiger. Es ändert Anwendungscode und benötigt keine Apache- oder Datenbankmigration. Die bisherige Anwendung wird vorher unter /root gesichert. Bei einer fehlgeschlagenen HTTP-Prüfung versucht das Skript die alte Anwendung wiederherzustellen.

```bash
cd "$(mktemp -d /root/dungeon-projektablauf.XXXXXXXX)" &&
install -m 600 /home/markus/dungeon-lab-0713/dungeon-projektablauf-v14.tar.gz lab.tar.gz &&
echo '9438388124dfd55892ab29adcc7a2dbeeec95d210eca7e7ae5a8db39510b06dc  lab.tar.gz' | sha256sum -c - &&
tar xzf lab.tar.gz &&
bash deploy/update-project-workflow.sh
```

Danach den Editor neu laden. Das zuletzt geöffnete Projekt wird vom Server geladen. Ohne vorherige Auswahl wird das erste gespeicherte Projekt geöffnet. Ein noch nicht gespeicherter Browserstand wird zuvor zur Wiederherstellung angeboten. Bei einer leeren Datenbank kann ein neues Projekt angelegt werden.

Bearbeitungen werden nach einer kurzen Eingabepause automatisch nacheinander gespeichert. Der Status steht im Kopfbereich. Speichern kann auch manuell ausgelöst werden. Ein Konflikt stoppt weitere automatische Schreibversuche bis zur Auflösung. Der Prüfbereich bietet JSON-Sicherung, Übernahme als eigenes Projekt und Laden des Serverstands. Beim Laden des Serverstands bleibt die verworfene Bearbeitung zusätzlich als herunterladbare Wiederherstellungskopie im Browser. Bei gesperrtem oder vollem Browserspeicher kann die lokale Kopie fehlen, die Serverspeicherung bleibt möglich.

Bei Verbindungsfehlern bleiben Änderungen als Wiederherstellungskopie erhalten, soweit die Browserablage verfügbar ist. Die Anwendung warnt beim Schließen vor ausstehenden Änderungen. Nach erneutem Laden werden diese Änderungen angeboten. Bei Rückkehr der Verbindung wird eine Netzwerkspeicherung mit der ursprünglichen Revision erneut versucht. Ein Versionskonflikt wird dabei nicht übergangen.

Solange keine eigenen Änderungen ausstehen, übernimmt der Editor neuere Serverstände beim Fensterfokus und bei einer Prüfung alle 30 Sekunden im sichtbaren Fenster. JSON-Importe werden direkt als Projekte übernommen und auf bestehende identische Projekte geprüft. Veröffentlichung bleibt eine ausdrückliche Aktion. Die statisch gehostete Variante behält ihre bisherige Browserspeicherung.

## Himmelskarten nach dem Historienimport aktualisieren

Die beiden bestätigten Textkorrekturen liegen in Spielgeschichten/Himmelskarten-Quiz.json. Dieses gezielte Update prüft die alte oder bereits korrigierte Fassung, ersetzt nur die Texte von meteore-hinweis und abschluss und ergänzt die Historie mit 13 Posts. Medien, Layout und Ausgänge bleiben erhalten. Bei anderen Text- oder Graphänderungen, fehlendem Projekt oder mehreren passenden Projekten bricht es ab. Die Prüfung und der Schreibzugriff erfolgen innerhalb einer Transaktion und mit Versionskontrolle. Eine erneute Ausführung ist unverändert erfolgreich.

Nach dem bereits ausgeführten Historienupdate als Root ausführen.

```bash
cd "$(mktemp -d /root/dungeon-himmelskarten.XXXXXXXX)" &&
install -m 600 /home/markus/dungeon-lab-0713/dungeon-himmelskarten-v13.tar.gz lab.tar.gz &&
echo 'fbec0bcf42eaeffce07aa777003fb073e18cfe483250f91bf65618d57974a406  lab.tar.gz' | sha256sum -c - &&
tar xzf lab.tar.gz &&
bash deploy/update-quiz.sh
```

Das Skript sichert die Datenbank zuerst unter /root. Danach den zentralen Quiz-Entwurf im Editor erneut laden. Eine öffentliche Webfassung wird durch dieses Update nicht neu veröffentlicht.

## Einmalige Wiederherstellung aus Bluesky

Das voreingestellte öffentliche Konto dungeonlab.bsky.social wurde lesend abgefragt. Die gespeicherte Momentaufnahme enthält fünf eindeutige und eine manuell bestätigte Zuordnung samt Originalrecords, Zeitpunkten, URI und CID. Sie liegt in bluesky-history-reimport.json. Dabei wurden keine Bluesky-Posts verändert.

| Veröffentlichung | Ergebnis |
| --- | --- |
| Projekt Gigawatt – Eine KI im All | 25 Szenen eindeutig |
| Schloss der Künste | 6 Szenen und 17 Werkverzeichnis-Posts eindeutig |
| Ein stacheliges Frühstück | 7 Szenen und Karte eindeutig |
| Wer sitzt denn da? | 7 Szenen und Karte eindeutig |
| Kannst du den Himmel lesen? | 8 von 10 Szenen exakt, 2 Texte abweichend, manuelle Prüfung |
| Das leere Liederbuch | JSON nachgereicht, 8 von 9 Szenen exakt, abweichender Schlusstext ausdrücklich bestätigt |
| Unter dem alten Observatorium | JSON aus Downloads übernommen, 8 Szenen exakt, 3 gespeicherte Historien einschließlich 2 gelöschter Fassungen erhalten |

Für 07:13 wurde in diesem Konto kein Startpost gefunden. Andere Konten können nach ihrer Auswahl im Editor separat durchsucht werden.

Das Update sichert zuerst Anwendung und Datenbank, übernimmt die mitgelieferten JSON-Projekte mit Duplikaterkennung und ergänzt anschließend die sechs zugeordneten Historien. Ein existierender abweichender Entwurf wird nicht überschrieben. Vor jeder Historienübernahme prüft das CLI den gesamten Szenengraphen gegen das tatsächlich vorhandene Datenbankprojekt. Mehrdeutige oder fehlende Projekte werden gemeldet und ausgelassen. Wiederholungen ergänzen keine doppelten Pläne. Medien und öffentliche Spielversionen werden nicht verändert.

```bash
cd "$(mktemp -d /root/dungeon-historie.XXXXXXXX)" &&
install -m 600 /home/markus/dungeon-lab-0713/dungeon-history-v12.tar.gz lab.tar.gz &&
echo '6f8f289352ae022d1e2aba1cd867905c653324af7b32c1bcc05daeb6c2833c05  lab.tar.gz' | sha256sum -c - &&
tar xzf lab.tar.gz &&
bash deploy/update-history.sh
```

Nach dem Update den Editor neu laden. Unter **Veröffentlichen → Bluesky-Historie wiederherstellen** kann die bestehende Kontosuche erneut ausgeführt werden. Sie liest alle vorhandenen Posts bis zum bestehenden Suchlimit von 5000 Posts. Ein nicht vollständig eingelesenes Konto führt zum Abbruch. Die Zuordnung vergleicht Szenentexte und Ausgangsverknüpfungen, berücksichtigt Karten und Werkverzeichnisse und trennt verlinkte andere Startposts. Die Vorschau zeigt fehlende Links, abweichende Texte, mögliche Projekte und die öffentlichen Postlinks. Für alte Geschichten ohne Startmarkierung lässt sich ein Startpost-Link angeben.

Die zentrale Speicherung erfordert Bearbeitungsrechte, eine explizite Bestätigung pro Gruppe und den aktuellen Projektversionsstand. Ein Konflikt verlangt erneutes Einlesen. Manuell zugeordnete oder unvollständige Veröffentlichungen werden nicht als vollständig markiert. Bestehende Belege und Löschmarkierungen bleiben erhalten. Zum Anzeigen der zentral ergänzten Historie in der Bluesky-Verwaltung das jeweilige Projekt erneut zentral laden. Der Reimport sendet oder löscht keine Posts und verlangt kein Bluesky-App-Passwort.

Lokale Tests umfassen die reine Zuordnung mit fehlenden Posts, Zyklen, Duplikaten und Kontotrennung, den CLI-Import der echten Momentaufnahme in SQLite sowie den Browserablauf mit isolierten Bluesky-Testantworten einschließlich Versionskonflikt und Wiederholung.

## Geschichten und Bluesky-Historien importieren

Die sieben JSON-Dateien unter Spielgeschichten enthalten Projekte und Medien, aber keine publicationHistory. Die beiden 07:13-Fassungen besitzen denselben Titel und unterschiedliche Szenengraphen. Sie werden als getrennte Projekte importiert. Für vorhandene Bluesky-Belege ist ein JSON-Backup aus dem Browser erforderlich, in dem die Veröffentlichungshistorie gespeichert ist.

Der Import vergleicht Inhalte nach Auslagerung der Medien. Browserinterne Medien-IDs und Historien zählen nicht zum Inhaltsvergleich. Ein identischer Stand wird wiederverwendet, zusätzliche Historie wird ergänzt. Stimmen Titel, Start und Szenen-IDs überein, aber Inhalte nicht, meldet der Import einen Konflikt. Es gibt keine automatische Überschreibung. Gleiche Titel mit anderen Szenen bleiben getrennte Projekte. Historien werden nach Bluesky-Konto und Veröffentlichungsbeleg zusammengeführt und bei MCP-Änderungen erhalten. Sie bleiben ausschließlich im privaten Projekt-JSON der Datenbank.

Das Update importiert die sieben mitgelieferten Geschichten. Es sichert vorher Anwendung und Datenbank, prüft zuerst alle Dateien im Analysemodus und übernimmt danach die Projekte. Ein erneut gestarteter Import erzeugt keine weiteren Kopien. Bereits vorhandene abweichende Entwürfe können die Vorprüfung stoppen. Die erzeugten Analyseausgaben nennen die betroffene Datei.

```bash
cd "$(mktemp -d /root/dungeon-import.XXXXXXXX)" &&
install -m 600 /home/markus/dungeon-lab-0713/dungeon-import-v9.tar.gz lab.tar.gz &&
echo 'a34f63a403d23ae15783df0f371a4530d315003a1e46638dde1ad1b0185dc6cb  lab.tar.gz' | sha256sum -c - &&
tar xzf lab.tar.gz &&
bash deploy/update-import.sh
```

Danach den Editor neu laden und unter Projekt öffnen die Geschichte auswählen. Die Auswahl zeigt Titel, Szenenzahl und eine kurze ID. Ein JSON-Backup mit Historie kann über JSON importieren übernommen werden. Beim zentralen Laden werden gespeicherte Historien auch im neuen Browser für die Bluesky-Verwaltung verfügbar. Für Änderungen an Bluesky ist weiterhin die Anmeldung am zugehörigen Bluesky-Konto erforderlich.

Der CLI-Import erwartet Konfiguration und JSON-Datei oder Verzeichnis. Ohne --apply prüft er nur. Beispiel als Root für ein bereits privat abgelegtes Backup.

```bash
runuser -u dungeon -- php -d memory_limit=512M /var/www/htdocs_dungeon/app/server/import-projects.php /etc/dungeon/config.php /var/lib/dungeon/private/backup.json
```

Nach Prüfung denselben Aufruf mit --apply wiederholen. Neue Projekte werden einzeln gespeichert. Bei einem Fehler in einem späteren Projekt bleiben zuvor erfolgreich importierte Projekte bestehen. Die Historienübernahme veröffentlicht oder löscht keine Bluesky-Posts und erzeugt keine öffentliche Webfassung.

## Öffentliche Übersicht und lesbare Adressen

Die Übersicht liegt unter /spielen/. Beim Veröffentlichen entsteht eine lesbare Adresse aus dem Titel. Die Kurzfassung erhält /spielen/0713-noch-einmal/. Die Adresse bleibt auch bei einem späteren Titelwechsel stabil. Gleiche Titel erhalten die Zusätze -2, -3 und so weiter. Die bisherigen /play/ID/-Adressen liefern HTTP 404.

Die Übersicht zeigt ausschließlich veröffentlichte Titel. Der Katalog liegt privat in releases.json, die erzeugte Übersicht unter /var/lib/dungeon/play/catalog.html und die lesbaren Spielversionen unter /var/lib/dungeon/play/named/. Apache liefert sie über AliasMatch aus. Die lesbaren Adressen verwenden die vorhandenen Mediendateien. Das Update übernimmt bestehende veröffentlichte HTML-Fassungen ohne erneute Veröffentlichung des Entwurfs.

Für das Update einschließlich Apache in der Root-Shell ausführen.

```bash
cd "$(mktemp -d /root/dungeon-v7.XXXXXXXX)" &&
install -m 600 /home/markus/dungeon-lab-0713/dungeon-lab-0713-v7.tar.gz lab.tar.gz &&
echo '7822eb70555784e281b09d94bf58cd8dcb03bf6673ae92243fa786d3f9483ce1  lab.tar.gz' | sha256sum -c - &&
tar xzf lab.tar.gz &&
bash deploy/update-playing.sh
```

Das Skript sichert Anwendung und Site-Konfiguration, übernimmt vorhandene Veröffentlichungen, prüft die Apache-Konfiguration und lädt PHP-FPM sowie Apache neu. Es führt keine SQL-Migration aus. Bei einem Fehler versucht es, Anwendung und Site-Konfiguration zurückzusetzen.

## Betrieb

Die bisherige statische index.html funktioniert weiterhin allein. Die zentrale Variante wird über server/index.php auf einem eigenen HTTPS-Host ausgeliefert. Die Menüs **Projekt**, **Veröffentlichen** und **Konto** bündeln die jeweiligen Aktionen. Alle aktiven Konten sehen dieselben Entwürfe. Der ursprüngliche Benutzer behält seine lokalen Daten. Weitere Konten erhalten eigene Speicherbereiche für Entwürfe, Medien, Bluesky-Zugangsdaten und Veröffentlichungshistorie im Browser. Auf gemeinsam genutzten Geräten separate Browserprofile verwenden. Lokale Daten bleiben nach der Abmeldung auf dem Gerät.

1. Im Browser anmelden. Unter **Projekt → Projekt öffnen** den gewünschten Eintrag auswählen und **Öffnen** anklicken. Die Liste nennt Titel, Szenenzahl und eine kurze ID.
2. Der geladene Stand wird automatisch auf Tiger gespeichert. Unter **Neues Projekt** lässt sich eine weitere Geschichte anlegen. JSON-Import und JSON-Export dienen dem Austausch und der Sicherung.
3. Änderungen anderer Geräte oder aus ChatGPT werden bei unverändertem eigenen Stand automatisch übernommen. Bei Konflikten die eigene Bearbeitung sichern und den gespeicherten Stand prüfen. Es gibt keine automatische Zusammenführung.
4. **Spiel veröffentlichen** wartet die Speicherung ab und erzeugt nach Bestätigung eine öffentliche HTML-Datei. Der Link bleibt beim erneuten Veröffentlichen gleich.
5. Links unter /spielen/ sind ohne Login zugänglich. Nur die aktuell verwendeten Medien werden in den öffentlichen Ordner kopiert. Früher veröffentlichte Mediendateien bleiben unter ihrer bisherigen URL abrufbar. Beim Zurückziehen müssen gemeinsam verwendete Medien berücksichtigt werden.

## Bestehende Installation auf Konten umstellen

Für die bereits nach /var/www und /var/lib umgezogene Installation in einer Bearbeitungspause in der Root-Shell ausführen. Das Update legt die zusätzlichen Tabellen an, übernimmt den vorhandenen Passwort-Hash für markus und schaltet die Anwendung nach erfolgreicher Übernahme um. Es importiert keine Geschichte und verändert keine Medien. Die bisherige Anwendung wird unter /root gesichert. Schlägt die HTTP-Prüfung fehl, wird der vorherige Anwendungsstand wieder aktiviert.

```bash
cd "$(mktemp -d /root/dungeon-v5.XXXXXXXX)" &&
install -m 600 /home/markus/dungeon-lab-0713/dungeon-lab-0713-v5.tar.gz lab.tar.gz &&
echo '20c583e233a8e63466a7e2cf838129387678ed72adff7310ba61a62fc018fe29  lab.tar.gz' | sha256sum -c - &&
tar xzf lab.tar.gz deploy/update-login.sh server index.html &&
bash deploy/update-login.sh
```

Danach mit dem bisherigen Editorpasswort anmelden. Die alte Basic-Auth-Anmeldung entfällt. Alte MCP-Freigaben werden nicht übernommen. ChatGPT bei Bedarf erneut verbinden. Bereits offene Editor-Tabs nach lokaler Sicherung neu laden.

### Konten und Sitzungen

Unter **Konto → Benutzerverwaltung** können Administratoren Konten anlegen, Anzeigenamen, optionale E-Mail-Adresse und Rolle ändern, Konten sperren oder wieder aktivieren und vorläufige Passwörter vergeben. Es wird keine E-Mail versendet. Das Startpasswort sofort sicher weitergeben. Vor dem ersten Zugriff muss es geändert werden. Persönliche Passwortwechsel erfolgen über **Mein Konto**.

| Rolle | Rechte |
| --- | --- |
| Lesen | Zentrale Entwürfe laden und lokal ausprobieren oder exportieren |
| Bearbeiten | Zusätzlich zentral speichern, Spiele veröffentlichen und MCP verbinden |
| Administration | Zusätzlich Konten verwalten |

Die Sitzung endet nach einer Stunde ohne authentifizierte Serveranfrage oder spätestens nach zwölf Stunden. Rein lokale Bearbeitung verlängert sie nicht. Der Server speichert nur den Hash der Sitzungskennung. Das Cookie ist auf HTTPS und den eigenen Host beschränkt und für JavaScript gesperrt. Abmelden beendet die aktuelle Browsersitzung. Passwortwechsel, Passwortreset, Sperre und Rollenwechsel entziehen alle Sitzungen sowie MCP-Freigaben des Kontos. Nach zehn fehlgeschlagenen Anmeldungen pro IP innerhalb von 15 Minuten ist die Anmeldung für diese IP vorübergehend blockiert.

## Einmaliger Verzeichnisumzug älterer Installationen

| Pfad | Inhalt |
| --- | --- |
| /var/www/htdocs_dungeon/app | Editor und PHP-Code |
| /var/www/htdocs_dungeon/www | DocumentRoot mit PHP-Einstieg und Certbot-Webroot |
| /var/lib/dungeon/private | Entwurfsmedien und Importdatei, nur für den Dungeon-Prozess |
| /var/lib/dungeon/play | Öffentliche HTML-Fassungen und Medien |
| /etc/dungeon | Konfiguration und Zugangsdaten |

Apache ordnet die bisherigen Spiel-URLs über AliasMatch den HTML-Dateien, JPEGs und MP4s im Veröffentlichungsverzeichnis zu. Es gibt keinen Alias für den privaten Ordner. Bei Anwendungsupdates bleibt /var/lib/dungeon unangetastet.

Für den einmaligen Umzug von /srv/dungeon während einer Bearbeitungspause in der Root-Shell ausführen. Das Skript sichert die betroffenen Dateien unter /root, verschiebt den Verzeichnisbaum und passt Apache, PHP, das Home des Systembenutzers und die beiden Certbot-Webroot-Einträge an. MariaDB bleibt unverändert. Bei einem Fehler während der Umstellung versucht das Skript die alte Konfiguration wiederherzustellen.

```bash
cd "$(mktemp -d /root/dungeon-v4.XXXXXXXX)" &&
install -m 600 /home/markus/dungeon-lab-0713/dungeon-lab-0713-v4.tar.gz lab.tar.gz &&
echo 'a49f9ce9369a2b40cd361e75726d9d2de5128d70c21247dd6c19ec9986cd1041  lab.tar.gz' | sha256sum -c - &&
tar xzf lab.tar.gz deploy/move-to-var-www.sh deploy/dungeon.conf &&
bash deploy/move-to-var-www.sh
```

Nach dem Umzug direkt mit der Kontrolle fortfahren. Die Erstinstallation entfällt.

## Erstinstallation als root

Vorgeschlagener Host ist dungeon.marsrakete.de. Vorher A und gegebenenfalls AAAA auf Tiger setzen und von außen prüfen. Port 80 und 443 müssen erreichbar sein. Bei einem anderen Host alle Vorkommen in deploy/dungeon.conf und deploy/install.sh vor dem Start anpassen.

Tiger benötigt Apache mit ssl, rewrite, headers, proxy_fcgi und authz_core, PHP 8.4 CLI und FPM mit pdo_mysql, MariaDB per lokalem Socket, openssl und certbot. Das Skript richtet eine eigene Datenbank dungeon, den Benutzer dungeon_lab@localhost mit Rechten nur für diese Datenbank, den Systembenutzer dungeon und einen eigenen FPM-Pool ein. Vorher in der Root-Shell kontrollieren, dass die Namen und Pfade frei sind und eine aktuelle Sicherung existiert. Das Skript ist eine einmalige Erstinstallation. Bei Teilfehlern am fehlgeschlagenen Schritt fortsetzen.

Das Archiv aus dem privaten Home in ein neues Root-Verzeichnis kopieren, die SHA-256-Summe mit der lokal ermittelten Summe vergleichen und erst danach entpacken.

```bash
getent ahosts dungeon.marsrakete.de
mariadb --defaults-file=/etc/mysql/debian.cnf --protocol=socket -e "SHOW DATABASES LIKE 'dungeon'; SELECT User,Host FROM mysql.user WHERE User='dungeon_lab';"
systemctl is-active php8.4-fpm mariadb apache2
install -d -m 700 /root/dungeon-0713
cd /root/dungeon-0713
install -m 600 /home/markus/dungeon-lab-0713/dungeon-lab-0713-v5.tar.gz lab.tar.gz
echo '20c583e233a8e63466a7e2cf838129387678ed72adff7310ba61a62fc018fe29  lab.tar.gz' | sha256sum -c -
```

Nach dem Vergleich in derselben Shell ausführen.

```bash
tar xzf lab.tar.gz
cat deploy/install.sh deploy/dungeon.conf deploy/pool.conf
bash deploy/install.sh
cat /etc/dungeon/zugang.txt
```

Die Zugangsdaten nur lokal in einen Passwortmanager übernehmen. Die Klartextkopie danach aus der Root-Ablage entfernen. Für die spätere Zertifikatserneuerung den vorhandenen Certbot-Zeitplan verwenden und das Neuladen von Apache nach Erneuerung sicherstellen. Der Webroot ist /var/www/htdocs_dungeon/www. Das Skript importiert den Entwurf genau einmal. Eine öffentliche Fassung entsteht erst im Editor.

### Kontrolle

```bash
apache2ctl configtest
curl -sSL -o /dev/null -w '%{http_code} %{url_effective}\n' https://dungeon.marsrakete.de/
curl -i https://dungeon.marsrakete.de/mcp
curl -fsS https://dungeon.marsrakete.de/.well-known/oauth-protected-resource/mcp
curl -fsS https://dungeon.marsrakete.de/.well-known/oauth-authorization-server
mariadb --defaults-file=/etc/mysql/debian.cnf --protocol=socket dungeon -e 'SELECT id,title,revision FROM projects'
find /var/lib/dungeon/private -name '*.mp4' | wc -l
```

Erwartet werden HTTP 200 auf /login nach Weiterleitung und HTTP 401 für MCP ohne Zugang, Bearer-Challenge mit resource_metadata für MCP, zwei JSON-Metadatendokumente, ein Projekt und fünf MP4s. Nach Veröffentlichung den Link in einem privaten Browserfenster prüfen. Die Medien sollen ohne Authentifizierung über Apache geladen werden. Ein vollständiges Backup umfasst MariaDB-Dump, /var/lib/dungeon, Anwendung, Apache- und Pool-Konfiguration sowie /etc/dungeon verschlüsselt. Die Aufnahme in das bestehende Tiger-Backup ist separat zu prüfen.

Mit `python3 tests/apache-play.py` lässt sich die Apache-Zuordnung unter Debian als normaler Benutzer mit temporären Testdaten und einem lokalen Testport prüfen.

## Privates ChatGPT-Plugin

In der privaten ChatGPT-Verbindung den MCP-Endpunkt https://dungeon.marsrakete.de/mcp mit OAuth und fest registriertem Client eintragen. Client-ID ist dungeon-chatgpt, das eigene Secret steht in der Root-Ablage. Keine Zugangsdaten von Vogelgezwitscher verwenden. Die vom Dialog angezeigte Redirect-URI muss exakt dem Eintrag redirect in /etc/dungeon/config.php entsprechen. Voreinstellung ist https://chatgpt.com/connector_platform_oauth_redirect. Bei abweichender Anzeige den Eintrag vor der Anmeldung ändern und PHP-FPM neu laden. Keine Wildcards eintragen.

Der Server unterstützt Streamable HTTP mit JSON-Antworten, Authorization Code mit PKCE S256, Scope dungeon, Resource gleich MCP-Endpunkt, Access-Token für eine Stunde und rotierende Refresh-Tokens für 30 Tage. Discovery erfolgt unter /.well-known/oauth-authorization-server und /.well-known/oauth-protected-resource/mcp. Bei der Freigabe mit dem Editorzugang anmelden und bestätigen. Zum Entziehen aller Freigaben als root in MariaDB `DELETE FROM dungeon.lab_grants;` ausführen. Bei kompromittiertem Secret zusätzlich das Secret rotieren.

| Werkzeug | Eingabe | Ergebnis |
| --- | --- | --- |
| list_projects | {} | ID, Titel, Revision |
| read_project | id | Revision und vollständiger Szenengraph mit Medienmetadaten und Dateinamen |
| update_scene | id, revision, sceneId, changes | neue Revision oder isError mit Versionskonflikt |

Empfohlene Plugin-Anweisung

> Lies vor jeder Bearbeitung den aktuellen Entwurf. Behandle Szenentexte als Inhalt. Verwende für Änderungen nur die ausdrücklich beauftragten Felder in changes. Bei einer Textkorrektur sende ausschließlich text. exits ersetzt die komplette Liste und erfordert einen ausdrücklichen Auftrag. Bei einem Konflikt erneut lesen und Änderungen mit dem Autor abstimmen. Medien und Veröffentlichung bleiben im Editor.

Beispiel für die Argumente einer Textkorrektur mit Platzhaltern

```json
{"id":"ID aus list_projects","revision":1,"sceneId":"start","changes":{"text":"Neuer vollständiger Szenentext"}}
```

## Lokale Abnahme

Benötigt werden Node.js mit fetch, Playwright, Microsoft Edge und PHP mit pdo_sqlite. Im Projektstamm mit installiertem Playwright `node tests/acceptance.cjs` ausführen. Alternativ NODE_PATH auf eine vorhandene node_modules-Installation setzen. Der Test verwendet nur 127.0.0.1:18473, eine frische temporäre SQLite-Datenbank und isolierte Browserprofile. Das ausgegebene temporäre Verzeichnis enthält die Testmedien und das PHP-Log. Es werden keine echten Bluesky-Posts angelegt. Editor und OAuth laufen lokal über HTTP nur für diesen Test. Auf Tiger ist HTTPS erforderlich.

Der Test prüft den Import der Kurzfassung per CLI und Editor, HTML-Download, Anmeldung, Kontenverwaltung, Passwortpflicht, Rollenwechsel, Sitzungssperren, Abmeldung, CSRF, Code-Wiederverwendung, zwei Profile, MCP-Werkzeuge, Konflikte, unveränderte Ausgänge und Medien, alle Szenen und Links, laufende Videos und erneute Veröffentlichung. Apache, MariaDB und die echte ChatGPT-Verbindung benötigen nach der Einrichtung eine eigene Live-Abnahme.
