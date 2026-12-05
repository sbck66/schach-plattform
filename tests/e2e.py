#!/usr/bin/env python3
"""
End-to-End-Test gegen eine laufende Installation (Apache + PHP + MySQL).

  python3 tests/e2e.py --base http://localhost/schach --webroot /var/www/html/schach \
      --db-name schach_test --db-user schach --db-pass geheim123

Ablauf: Installation, Anmeldung, Sperre nach Fehlversuchen, Update hochladen und
einspielen, manipuliertes Paket ablehnen, fehlschlagendes Update automatisch
zurücksetzen, erfolgreiches Update manuell zurücksetzen.
Die Test-Pakete werden in einer Kopie des Repositories gebaut.
"""
from __future__ import annotations

import argparse
import http.cookiejar
import io
import json
import re
import shutil
import subprocess
import sys
import tempfile
import urllib.parse
import urllib.request
import uuid
import zipfile
from pathlib import Path

REPO = Path(__file__).resolve().parent.parent
ok_count = 0


def check(cond: bool, msg: str) -> None:
    global ok_count
    if not cond:
        print(f"FEHLER: {msg}")
        sys.exit(1)
    ok_count += 1
    print(f"  ok  {msg}")


class Client:
    def __init__(self, base: str):
        self.base = base.rstrip("/")
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))

    def req(self, path: str, data: bytes | None = None, headers: dict | None = None) -> tuple[int, str, str]:
        r = urllib.request.Request(self.base + path, data=data, headers=headers or {})
        try:
            with self.op.open(r) as resp:
                return resp.status, resp.read().decode("utf-8", "replace"), resp.geturl()
        except urllib.error.HTTPError as e:
            return e.code, e.read().decode("utf-8", "replace"), e.geturl()

    def get(self, path: str):
        return self.req(path)

    def post(self, path: str, fields: dict):
        return self.req(path, urllib.parse.urlencode(fields).encode(), {"Content-Type": "application/x-www-form-urlencoded"})

    def upload(self, path: str, fields: dict, fname: str, content: bytes):
        b = uuid.uuid4().hex
        body = io.BytesIO()
        for k, v in fields.items():
            body.write(f'--{b}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode())
        body.write(f'--{b}\r\nContent-Disposition: form-data; name="package"; filename="{fname}"\r\n'
                   f"Content-Type: application/zip\r\n\r\n".encode() + content + b"\r\n")
        body.write(f"--{b}--\r\n".encode())
        return self.req(path, body.getvalue(), {"Content-Type": f"multipart/form-data; boundary={b}"})


def csrf(html: str) -> str:
    m = re.search(r'name="csrf" value="([0-9a-f]+)"', html)
    assert m, "kein CSRF-Token gefunden"
    return m.group(1)


def sh(*args, cwd=None):
    return subprocess.run(args, cwd=cwd, check=True, capture_output=True, text=True).stdout


def build_test_packages(tmp: Path) -> dict[str, Path]:
    """Baut drei Pakete: 0.1.1 (gültig), 0.1.2 (Migration schlägt fehl), manipuliert."""
    repo = tmp / "repo"
    sh("git", "clone", "-q", str(REPO), str(repo))
    sh("git", "tag", "v0.1.0", cwd=repo)
    g = ["git", "-c", "user.name=t", "-c", "user.email=t@t"]
    s = repo / "src/schach"

    # 0.1.1: Datei geändert, Datei neu, Datei gelöscht, Migration mit Rückweg und Tabellensicherung
    (s / "_intern/VERSION").write_text("0.1.1\n")
    idx = s / "index.php"
    idx.write_text(idx.read_text().replace("Hier entsteht", "TESTVERSION 0.1.1 – Hier entsteht"))
    (s / "api/neu.php").write_text("<?php echo 'neu';\n")
    (s / "api/status.php").unlink()
    (s / "_intern/migrations/0002_testtabelle.sql").write_text(
        "-- backup_tables: settings\n"
        "CREATE TABLE test_neu (id INT PRIMARY KEY) ENGINE=InnoDB;\n"
        "INSERT INTO settings (k, v) VALUES ('test', 'aus 0.1.1');\n")
    (s / "_intern/migrations/0002_testtabelle.down.sql").write_text("DROP TABLE IF EXISTS test_neu;\n")
    (repo / "CHANGELOG.md").write_text((repo / "CHANGELOG.md").read_text() + "\n## 0.1.1\n\n- Testupdate\n")
    sh("git", "add", "-A", cwd=repo); sh(*g, "commit", "-qm", "0.1.1", cwd=repo); sh("git", "tag", "v0.1.1", cwd=repo)
    sh(sys.executable, "tools/build.py", "update", "--since", "v0.1.0", cwd=repo)
    p011 = repo / "dist/schach-update-0.1.1.zip"

    # 0.1.2: Migration schlägt fehl -> automatisches Zurücksetzen
    (s / "_intern/VERSION").write_text("0.1.2\n")
    idx.write_text(idx.read_text().replace("TESTVERSION 0.1.1", "TESTVERSION 0.1.2"))
    (s / "_intern/migrations/0003_kaputt.sql").write_text("CREATE TABLE test_ok (id INT) ENGINE=InnoDB;\nSELECT * FROM gibt_es_nicht;\n")
    sh("git", "add", "-A", cwd=repo); sh(*g, "commit", "-qm", "0.1.2", cwd=repo)
    sh(sys.executable, "tools/build.py", "update", "--since", "v0.1.1", cwd=repo)
    p012 = repo / "dist/schach-update-0.1.2.zip"

    # Manipuliert: Inhalt einer Datei verändern, Manifest bleibt
    bad = tmp / "schach-update-manipuliert.zip"
    with zipfile.ZipFile(p011) as zi, zipfile.ZipFile(bad, "w") as zo:
        for item in zi.infolist():
            data = zi.read(item.filename)
            if item.filename == "files/index.php":
                data += b"<?php /* boese */ ?>"
            zo.writestr(item, data)
    return {"ok": p011, "fail": p012, "bad": bad}


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("--base", required=True)
    ap.add_argument("--webroot", required=True)
    ap.add_argument("--db-name", required=True)
    ap.add_argument("--db-user", required=True)
    ap.add_argument("--db-pass", required=True)
    a = ap.parse_args()
    web = Path(a.webroot)
    tmp = Path(tempfile.mkdtemp())
    pk = build_test_packages(tmp)
    c = Client(a.base)

    print("Installation")
    st, html, url = c.get("/")
    check(url.endswith("/install/"), "Startseite leitet vor der Installation zum Installer")
    st, html, _ = c.get("/install/")
    check(st == 200 and "Systemprüfung" in html, "Installer zeigt Systemprüfung")
    check("✘" not in html.split("intern-check")[0], "keine roten Punkte in der Systemprüfung")
    form = {"csrf": csrf(html), "db_host": "localhost", "db_port": "3306", "db_name": a.db_name,
            "db_user": a.db_user, "db_pass": a.db_pass, "admin_pw": "kurz", "admin_pw2": "kurz"}
    st, html, _ = c.post("/install/", form)
    check("mindestens 10 Zeichen" in html, "zu kurzes Passwort wird abgelehnt")
    form.update(csrf=csrf(html), admin_pw="Springer-e4-2026", admin_pw2="Springer-e4-2026", db_pass="falsch")
    st, html, _ = c.post("/install/", form)
    check("Verbindung zur Datenbank fehlgeschlagen" in html, "falsches DB-Passwort wird gemeldet")
    form.update(csrf=csrf(html), db_pass=a.db_pass)
    st, html, _ = c.post("/install/", form)
    check("Installation abgeschlossen" in html, "Installation erfolgreich")
    check((web / "_intern/config.php").is_file(), "config.php angelegt")
    st, html, _ = c.get("/install/")
    check(st == 403, "Installer danach gesperrt")
    st, html, _ = c.get("/")
    check(st == 200 and "Hier entsteht" in html, "Startseite erreichbar")

    print("Anmeldung")
    st, html, _ = c.get("/admin/")
    check("Admin-Passwort" in html, "Admin verlangt Anmeldung")
    st, html, _ = c.post("/admin/", {"csrf": csrf(html), "password": "falsch"})
    check("Passwort ist falsch" in html, "falsches Passwort abgelehnt")
    st, html, _ = c.post("/admin/", {"csrf": csrf(html), "password": "Springer-e4-2026"})
    check("Installierte Version" in html and "0.1.0" in html, "Anmeldung klappt, Übersicht zeigt 0.1.0")

    print("Sperre nach Fehlversuchen")
    c2 = Client(a.base)
    for _ in range(5):
        st, html, _ = c2.get("/admin/")
        c2.post("/admin/", {"csrf": csrf(html), "password": "x"})
    st, html, _ = c2.get("/admin/")
    st, html, _ = c2.post("/admin/", {"csrf": csrf(html), "password": "Springer-e4-2026"})
    check("Zu viele Fehlversuche" in html, "nach 5 Fehlversuchen gesperrt, auch mit richtigem Passwort")
    sh("sudo", "-n", "mysql", a.db_name, "-e", "DELETE FROM login_attempts")

    print("Manipuliertes Paket")
    st, html, _ = c.get("/admin/?p=updates")
    st, html, url = c.upload("/admin/index.php", {"csrf": csrf(html), "action": "upload"}, pk["bad"].name, pk["bad"].read_bytes())
    check("Prüfsumme stimmt nicht: index.php" in html, "Manipulation erkannt")
    check("Jetzt einspielen" not in html, "kein Einspielen-Knopf bei Fehlern")

    print("Update 0.1.1")
    st, html, _ = c.upload("/admin/index.php", {"csrf": csrf(html), "action": "upload"}, pk["ok"].name, pk["ok"].read_bytes())
    check("0.1.0 → <strong>0.1.1" in html and "Testupdate" in html, "Paket wird mit Changelog angezeigt")
    st, html, _ = c.post("/admin/index.php", {"csrf": csrf(html), "action": "apply", "name": pk["ok"].name})
    check("erfolgreich eingespielt" in html, "Update eingespielt")
    check((web / "_intern/VERSION").read_text().strip() == "0.1.1", "VERSION ist 0.1.1")
    check("TESTVERSION 0.1.1" in c.get("/")[1], "geänderte Datei aktiv")
    check(c.get("/api/neu.php")[1] == "neu", "neue Datei aktiv")
    check(c.get("/api/status.php")[0] == 404, "gelöschte Datei entfernt")
    rows = sh("sudo", "-n", "mysql", "-N", a.db_name, "-e", "SELECT v FROM settings WHERE k='test'; SHOW TABLES LIKE 'test_neu';")
    check("aus 0.1.1" in rows and "test_neu" in rows, "Migration ausgeführt")
    check((web / "_intern/config.php").is_file(), "config.php unangetastet")
    check(not (web / "_intern/maintenance.flag").exists(), "Wartungsmodus wieder aus")

    print("Fehlschlagendes Update 0.1.2")
    st, html, _ = c.get("/admin/?p=updates")
    st, html, _ = c.upload("/admin/index.php", {"csrf": csrf(html), "action": "upload"}, pk["fail"].name, pk["fail"].read_bytes())
    st, html, _ = c.post("/admin/index.php", {"csrf": csrf(html), "action": "apply", "name": pk["fail"].name})
    check("alter Stand wurde wiederhergestellt" in html, "Fehler gemeldet und automatisch zurückgesetzt")
    check((web / "_intern/VERSION").read_text().strip() == "0.1.1", "weiterhin 0.1.1")
    check("TESTVERSION 0.1.1" in c.get("/")[1], "Dateien von 0.1.1 wiederhergestellt")
    check(not (web / "_intern/migrations/0003_kaputt.sql").exists(), "neue Datei des fehlerhaften Updates entfernt")
    check(not (web / "_intern/maintenance.flag").exists(), "Wartungsmodus aus")

    print("Zurücksetzen 0.1.1 → 0.1.0")
    st, html, _ = c.get("/admin/?p=backups")
    m = re.search(r'name="action" value="rollback"><input type="hidden" name="id" value="([^"]+)"', html)
    check(m is not None, "Zurücksetzen wird angeboten")
    st, html, _ = c.post("/admin/index.php", {"csrf": csrf(html), "action": "rollback", "id": m.group(1)})
    check("Zurückgesetzt auf Version 0.1.0" in html, "Zurücksetzen erfolgreich")
    check((web / "_intern/VERSION").read_text().strip() == "0.1.0", "VERSION ist wieder 0.1.0")
    check(c.get("/api/status.php")[0] == 200, "gelöschte Datei wiederhergestellt")
    check(c.get("/api/neu.php")[0] == 404, "neue Datei entfernt")
    check("TESTVERSION" not in c.get("/")[1], "alte Startseite zurück")
    rows = sh("sudo", "-n", "mysql", "-N", a.db_name, "-e", "SELECT COUNT(*) FROM settings WHERE k='test'; SHOW TABLES LIKE 'test_neu'; SELECT version FROM schema_migrations;")
    check(rows.split()[0] == "0" and "test_neu" not in rows and "0002" not in rows, "Datenbank zurückgesetzt")

    print("Protokoll")
    st, html, _ = c.get("/admin/?p=log")
    check(html.count("<tr") >= 4, "Protokoll enthält Einträge")

    shutil.rmtree(tmp, ignore_errors=True)
    print(f"\nAlle {ok_count} Prüfungen bestanden.")


if __name__ == "__main__":
    main()
