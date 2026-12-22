"""Prüft die Spiel-URLs in einer isolierten Apache-Instanz auf Debian."""
from pathlib import Path
import http.client
import socket
import subprocess
import tempfile
import time


def request(port, path, headers=None):
    """Fragt den lokalen Testport mit Pfad und optionalen Headern ab. Liefert Status und Bytes."""
    client = http.client.HTTPConnection("127.0.0.1", port, timeout=3)
    try:
        client.request("GET", path, headers=headers or {})
        response = client.getresponse()
        return response.status, response.read()
    finally:
        client.close()


def verify(root):
    """Erzeugt Testdaten im temporären Verzeichnis und prüft Apache. Keine Rückgabe."""
    site = (Path(__file__).resolve().parents[1] / "deploy/dungeon.conf").read_text()
    rules = site.split("    AliasMatch", 1)[1].split("</VirtualHost>", 1)[0]
    rules = ("AliasMatch" + rules).replace("/var/lib/dungeon", str(root / "data"))
    game = "a" * 24
    asset = "b" * 64
    play = root / "data/play"
    for folder in (root / "www", root / "data/private", play / game, play / "media", play / "named/0713-noch-einmal"):
        folder.mkdir(parents=True, exist_ok=True)
    (root / "www/index.php").write_bytes(b"editor")
    (root / "data/private/import.json").write_bytes(b"private")
    (play / game / "index.html").write_bytes(b"game")
    (play / game / "draft.txt").write_bytes(b"draft")
    (play / "catalog.html").write_bytes(b"catalog")
    (play / "named/0713-noch-einmal/index.html").write_bytes(b"game")
    for ext in (".mp4", ".jpg"):
        (play / "media" / (asset + ext)).write_bytes(b"012345")
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    conf = root / "apache.conf"
    conf.write_text(f"""
ServerRoot "{root}"
ServerName localhost
DefaultRuntimeDir "{root}"
PidFile "{root}/pid"
ErrorLog "{root}/errors"
Listen 127.0.0.1:{port}
Include /etc/apache2/mods-available/mpm_event.load
Include /etc/apache2/mods-available/authz_core.load
Include /etc/apache2/mods-available/alias.load
Include /etc/apache2/mods-available/headers.load
Include /etc/apache2/mods-available/rewrite.load
<Directory />
    Require all denied
</Directory>
<VirtualHost 127.0.0.1:{port}>
    DocumentRoot "{root}/www"
    <Directory "{root}/www">
        Require all granted
    </Directory>
    {rules}
</VirtualHost>
""")
    with subprocess.Popen(["/usr/sbin/apache2", "-X", "-f", str(conf)]) as server:
        try:
            for attempt in range(50):
                if server.poll() is not None:
                    raise RuntimeError((root / "errors").read_text())
                try:
                    result = request(port, "/")
                    break
                except ConnectionRefusedError:
                    time.sleep(.05)
            assert result == (200, b"editor"), result
            for suffix in ("", "index.html"):
                result = request(port, f"/play/{game}/{suffix}")
                assert result[0] == 404, result
            assert request(port, f"/play/media/{asset}.jpg")[0] == 404
            assert request(port, "/spielen/") == (200,b"catalog")
            assert request(port, "/spielen/0713-noch-einmal/") == (200,b"game")
            assert request(port, "/spielen/0713-noch-einmal/index.html") == (200,b"game")
            assert request(port, "/spielen")[0] == 301
            assert request(port, f"/spielen/media/{asset}.mp4", {"Range":"bytes=1-3"}) == (206,b"123")
            assert request(port, f"/play/media/{asset}.mp4", {"Range": "bytes=1-3"})[0] == 404
            for path in ("/spielen/unbekannt/", "/spielen/private/import.json", "/spielen/media/", "/play/", "/play/private/import.json", f"/play/{game}/draft.txt", "/play/media/"):
                assert request(port, path)[0] in (403, 404), path
            print("OK: Editor, Spiel-URLs, JPEG, MP4-Range, private Dateien und Verzeichniszugriff")
        finally:
            server.terminate()


if __name__ == "__main__":
    with tempfile.TemporaryDirectory() as temp:
        verify(Path(temp))
