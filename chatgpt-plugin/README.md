# Privates ChatGPT-Plugin für Dungeon Lab

Version 0.1.1 ergänzt eine unverändert aus dem SVG-Favicon gerasterte PNG-Datei mit 512 × 512 Pixeln. Logo und Composer-Icon verweisen darauf. Der gespeicherte Release wurde anschließend auf beide Verweise, PNG-Dateigröße und unveränderte MCP-Konfiguration geprüft. Die sichtbare Darstellung in der Plugin-Oberfläche ist noch zu bestätigen. Die ursprüngliche Ursache für das Standardsymbol ist nicht abschließend festgestellt.

Der aktuelle Release ist splugrel_6b2b59ea3d04819186e594f6c190a3ac. Das Teilarchiv bluesky-dungeon-lab-icon-0.1.1.zip enthält nur die beiden Manifeste und das PNG für die Aktualisierung des vorhandenen Plugins.

Das private Plugin wurde im persönlichen Konto angelegt.

[Bluesky Dungeon Lab öffnen](https://chatgpt.com/plugins/plugins_6b2b562a69c8819192ab4caaacd1a160)

Der Quellordner bluesky-dungeon-lab enthält das portable Plugin mit MCP-Verbindung und Werkstatt-Skill. Die ZIP-Datei daneben wurde geprüft und hochgeladen. Die Serveranwendung bleibt auf Tiger.

## Verbindung

Das Plugin benötigt eine eigene OAuth-Verbindung zum Dungeon Lab. Installation und Freigabe erfolgen über den Plugin-Dialog. Das Passwort für den Editor und das OAuth-Client-Secret sind verschiedene Zugangsdaten.

| Einstellung | Wert |
| --- | --- |
| MCP-Endpunkt | https://dungeon.marsrakete.de/mcp |
| Transport | Streamable HTTP |
| Anmeldung | OAuth |
| Client-Modus | Vorregistriert |
| Client-ID | dungeon-chatgpt |
| Token-Authentifizierung | client_secret_post |
| Scope | dungeon |

Das Client-Secret ausschließlich in der Verbindungsverwaltung hinterlegen. Als Root auf Tiger lokal anzeigen.

```bash
php -r '$config=require "/etc/dungeon/config.php"; echo $config["secret"], PHP_EOL;'
```

Den exakten Redirect aus der Verbindungsverwaltung mit redirect in /etc/dungeon/config.php vergleichen. Die bisherige Installation verwendet als Voreinstellung https://chatgpt.com/connector_platform_oauth_redirect. OAuth-Metadaten und Ressourcen-Challenge wurden live geprüft. Der authentifizierte Werkzeugzugriff muss nach dem Verbinden geprüft werden. Keine Secrets in Plugin-Dateien, Git oder Chat übernehmen.

## Abnahme nach dem Verbinden

Zuerst list_projects aufrufen. Danach ein Projekt mit read_project lesen. Dabei keine Änderungen zum Testen der Anmeldung vornehmen. update_scene nur auf ausdrücklichen Änderungsauftrag anwenden. Reine Textänderungen senden ausschließlich changes.text. Nach einer Änderung das Projekt erneut lesen und das unveränderte Umfeld prüfen.

Der Server bietet die Werkzeuge list_projects, read_project und update_scene. Die Namen und Schemata wurden anhand des zugehörigen Quellcodes geprüft. Eine Live-Ermittlung mit OAuth steht bis zur Freigabe aus.

Der Skill unterstützt Lektorat, Analyse von Verzweigungen und begrenzte Szenenänderungen. Die öffentliche Spielversion wird erst durch erneute Veröffentlichung im Editor aktualisiert. Medienänderungen, neue Szenen und neue Projekte sind derzeit keine MCP-Werkzeuge.

Die Erstellung wurde unter der privaten Plugin-ID plugins_6b2b562a69c8819192ab4caaacd1a160 und der Release-ID splugrel_6b2b562ba5208191b6b964c491c92c6c bestätigt. Der gespeicherte Release enthält den Werkstatt-Skill und den OAuth-MCP-Eintrag. Der Host hat zusätzlich Kompatibilitätsdateien erzeugt und die Autorangaben aus dem Konto übernommen. Für spätere Updates dieses vorhandene Plugin verwenden.
