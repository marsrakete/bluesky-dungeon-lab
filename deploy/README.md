# Installation und Serverkonfiguration

| Datei | Zweck |
| --- | --- |
| [install.sh](install.sh) | Einmalige Erstinstallation auf einem noch nicht eingerichteten Tiger-Host |
| [dungeon.conf](dungeon.conf) | Apache-Site mit HTTPS, PHP-FPM und öffentlicher Spielauslieferung |
| [pool.conf](pool.conf) | PHP-FPM-Pool für den Systembenutzer dungeon |

Die aktuelle Betriebs- und Installationsanleitung steht in [TIGER.md](../TIGER.md).

Der Ordner wird von der laufenden App nicht benötigt. Reguläre Codeänderungen können als markus im Anwendungsverzeichnis installiert werden. Änderungen an Systemkonfiguration, Diensten und Datenbankschema bleiben Root-Aufgaben.

Die erledigten Update- und Umzugsskripte wurden entfernt. Ihre bisherigen Fassungen und die damaligen Befehle sind über die Git-Historie nachvollziehbar.
