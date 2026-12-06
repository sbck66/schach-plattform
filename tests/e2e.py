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


def bump(v: str, n: int) -> str:
    a, b, c = (int(x) for x in v.split("."))
    return f"{a}.{b}.{c + n}"


def build_test_packages(tmp: Path) -> dict[str, Path | str]:
    """Baut drei Pakete auf Basis des aktuellen Stands V: V+1 (gültig), V+2 (Migration schlägt fehl), manipuliert."""
    repo = tmp / "repo"
    sh("git", "clone", "-q", str(REPO), str(repo))
    sh("git", "tag", "-f", "e2e-basis", cwd=repo)
    g = ["git", "-c", "user.name=t", "-c", "user.email=t@t"]
    s = repo / "src/schach"
    base = (s / "_intern/VERSION").read_text().strip()
    v1, v2 = bump(base, 1), bump(base, 2)

    # V+1: Datei geändert, Datei neu, Datei gelöscht, Migration mit Rückweg und Tabellensicherung
    (s / "_intern/VERSION").write_text(v1 + "\n")
    (s / "api/marker.php").write_text("<?php echo 'TESTVERSION " + v1 + "';\n")
    (s / "api/neu.php").write_text("<?php echo 'neu';\n")
    (s / "api/status.php").unlink()
    (s / "_intern/migrations/0900_testtabelle.sql").write_text(
        "-- backup_tables: settings\n"
        "CREATE TABLE test_neu (id INT PRIMARY KEY) ENGINE=InnoDB;\n"
        "INSERT INTO settings (k, v) VALUES ('test', 'aus " + v1 + "');\n")
    (s / "_intern/migrations/0900_testtabelle.down.sql").write_text("DROP TABLE IF EXISTS test_neu;\n")
    (repo / "CHANGELOG.md").write_text((repo / "CHANGELOG.md").read_text() + f"\n## {v1}\n\n- Testupdate\n")
    sh("git", "add", "-A", cwd=repo); sh(*g, "commit", "-qm", v1, cwd=repo); sh("git", "tag", "-f", "e2e-v1", cwd=repo)
    sh(sys.executable, "tools/build.py", "update", "--since", "e2e-basis", cwd=repo)
    p1 = repo / f"dist/schach-update-{v1}.zip"

    # V+2: Migration schlägt fehl -> automatisches Zurücksetzen
    (s / "_intern/VERSION").write_text(v2 + "\n")
    (s / "api/marker.php").write_text("<?php echo 'TESTVERSION " + v2 + "';\n")
    (s / "_intern/migrations/0901_kaputt.sql").write_text("CREATE TABLE test_ok (id INT) ENGINE=InnoDB;\nSELECT * FROM gibt_es_nicht;\n")
    sh("git", "add", "-A", cwd=repo); sh(*g, "commit", "-qm", v2, cwd=repo)
    sh(sys.executable, "tools/build.py", "update", "--since", "e2e-v1", cwd=repo)
    p2 = repo / f"dist/schach-update-{v2}.zip"

    # Manipuliert: Inhalt einer Datei verändern, Manifest bleibt
    bad = tmp / "schach-update-manipuliert.zip"
    with zipfile.ZipFile(p1) as zi, zipfile.ZipFile(bad, "w") as zo:
        for item in zi.infolist():
            data = zi.read(item.filename)
            if item.filename == "files/api/marker.php":
                data += b"<?php /* boese */ ?>"
            zo.writestr(item, data)
    return {"ok": p1, "fail": p2, "bad": bad, "base": base, "v1": v1, "v2": v2}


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

    print("Privat: ohne Anmeldung nichts sichtbar")
    st, html, _ = c.get("/")
    check(st == 200 and "Diese Schachplattform ist privat" in html and 'id="app"' not in html, "Startseite zeigt nur die Anmeldung")
    check(c.get("/app.html")[0] == 403, "app.html direkt gesperrt")
    check(c.get("/?p=updates")[1].count("Diese Schachplattform ist privat") == 1, "Verwaltung verlangt Anmeldung")
    check(c.get("/?p=quelltext")[1].count("Diese Schachplattform ist privat") == 1, "Quelltext verlangt Anmeldung")
    st, body, _ = c.get("/api/explorer.php?quelle=meister&fen=x")
    check(st == 401 and json.loads(body).get("login") is True, "Eröffnungs-Schnittstelle verlangt Anmeldung")
    check(c.get("/api/status.php")[0] == 401, "Status-Schnittstelle verlangt Anmeldung")
    st, html, url = c.get("/admin/")
    check(url.endswith("/?p=home&von=admin") and "Diese Schachplattform ist privat" in html, "alte Adresse /admin/ leitet weiter")
    st, html, _ = c.post("/", {"action": "upload"})
    check("Diese Schachplattform ist privat" in html, "Formulare der Verwaltung ohne Anmeldung wirkungslos")

    print("Anmeldung")
    st, html, _ = c.get("/")
    st, html, _ = c.post("/", {"csrf": csrf(html), "action": "login", "password": "falsch"})
    check("Passwort ist falsch" in html, "falsches Passwort abgelehnt")
    st, html, _ = c.post("/", {"csrf": csrf(html), "action": "login", "password": "Springer-e4-2026"})
    check(st == 200 and 'id="app"' in html and '<meta name="csrf"' in html, "Anmeldung klappt, App wird ausgeliefert")
    check(not any(k.name == "schach_merken" for k in c.jar), "ohne Haken kein „angemeldet bleiben“")
    st, html, _ = c.get("/?p=home")
    check("Installierte Version" in html and pk["base"] in html and ">Verwaltung<" in html, f"Verwaltung im Menü, Übersicht zeigt {pk['base']}")
    st, html, _ = c.get("/?p=updates")
    check("#/analyse" in html, "Verwaltung zeigt das App-Menü")

    print("Sperre nach Fehlversuchen")
    c2 = Client(a.base)
    for _ in range(5):
        st, html, _ = c2.get("/")
        c2.post("/", {"csrf": csrf(html), "action": "login", "password": "x"})
    st, html, _ = c2.get("/")
    st, html, _ = c2.post("/", {"csrf": csrf(html), "action": "login", "password": "Springer-e4-2026"})
    check("Zu viele Fehlversuche" in html, "nach 5 Fehlversuchen gesperrt, auch mit richtigem Passwort")
    sh("sudo", "-n", "mysql", a.db_name, "-e", "DELETE FROM login_attempts")

    print("Manipuliertes Paket")
    st, html, _ = c.get("/?p=updates")
    st, html, url = c.upload("/", {"csrf": csrf(html), "action": "upload"}, pk["bad"].name, pk["bad"].read_bytes())
    check("Prüfsumme stimmt nicht: api/marker.php" in html, "Manipulation erkannt")
    check("Jetzt einspielen" not in html, "kein Einspielen-Knopf bei Fehlern")

    print(f"Update {pk['v1']}")
    st, html, _ = c.upload("/", {"csrf": csrf(html), "action": "upload"}, pk["ok"].name, pk["ok"].read_bytes())
    check(f"{pk['base']} → <strong>{pk['v1']}" in html and "Testupdate" in html, "Paket wird mit Changelog angezeigt")
    st, html, _ = c.post("/", {"csrf": csrf(html), "action": "apply", "name": pk["ok"].name})
    check("erfolgreich eingespielt" in html, "Update eingespielt")
    check((web / "_intern/VERSION").read_text().strip() == pk["v1"], f"VERSION ist {pk['v1']}")
    check(c.get("/api/marker.php")[1] == f"TESTVERSION {pk['v1']}", "neue Datei aktiv (Marker)")
    check(c.get("/api/neu.php")[1] == "neu", "neue Datei aktiv")
    check(c.get("/api/status.php")[0] == 404, "gelöschte Datei entfernt")
    rows = sh("sudo", "-n", "mysql", "-N", a.db_name, "-e", "SELECT v FROM settings WHERE k='test'; SHOW TABLES LIKE 'test_neu';")
    check(f"aus {pk['v1']}" in rows and "test_neu" in rows, "Migration ausgeführt")
    check((web / "_intern/config.php").is_file(), "config.php unangetastet")
    check(not (web / "_intern/maintenance.flag").exists(), "Wartungsmodus wieder aus")

    print(f"Fehlschlagendes Update {pk['v2']}")
    st, html, _ = c.get("/?p=updates")
    st, html, _ = c.upload("/", {"csrf": csrf(html), "action": "upload"}, pk["fail"].name, pk["fail"].read_bytes())
    st, html, _ = c.post("/", {"csrf": csrf(html), "action": "apply", "name": pk["fail"].name})
    check("alter Stand wurde wiederhergestellt" in html, "Fehler gemeldet und automatisch zurückgesetzt")
    check((web / "_intern/VERSION").read_text().strip() == pk["v1"], f"weiterhin {pk['v1']}")
    check(c.get("/api/marker.php")[1] == f"TESTVERSION {pk['v1']}", "Dateien wiederhergestellt")
    check(not (web / "_intern/migrations/0901_kaputt.sql").exists(), "neue Datei des fehlerhaften Updates entfernt")
    check(not (web / "_intern/maintenance.flag").exists(), "Wartungsmodus aus")

    print(f"Zurücksetzen {pk['v1']} → {pk['base']}")
    st, html, _ = c.get("/?p=backups")
    m = re.search(r'name="action" value="rollback"><input type="hidden" name="id" value="([^"]+)"', html)
    check(m is not None, "Zurücksetzen wird angeboten")
    st, html, _ = c.post("/", {"csrf": csrf(html), "action": "rollback", "id": m.group(1)})
    check(f"Zurückgesetzt auf Version {pk['base']}" in html, "Zurücksetzen erfolgreich")
    check((web / "_intern/VERSION").read_text().strip() == pk["base"], f"VERSION ist wieder {pk['base']}")
    check(c.get("/api/status.php")[0] == 200, "gelöschte Datei wiederhergestellt")
    check(c.get("/api/neu.php")[0] == 404, "neue Datei entfernt")
    check(c.get("/api/marker.php")[0] == 404, "Marker-Datei entfernt")
    rows = sh("sudo", "-n", "mysql", "-N", a.db_name, "-e", "SELECT COUNT(*) FROM settings WHERE k='test'; SHOW TABLES LIKE 'test_neu'; SELECT version FROM schema_migrations;")
    check(rows.split()[0] == "0" and "test_neu" not in rows and "0900" not in rows, "Datenbank zurückgesetzt")

    print("Eröffnungsdatenbank")
    start_fen = "rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq -"
    api = "/api/explorer.php?quelle=meister&fen=" + urllib.parse.quote(start_fen)
    st, body, _ = c.get(api)
    check(st == 200 and json.loads(body) == {"moves": [], "total": 0, "daten": None}, "Schnittstelle antwortet ohne Daten leer")
    check(c.get("/api/explorer.php?quelle=xyz&fen=" + urllib.parse.quote(start_fen))[0] == 400, "unbekannte Quelle abgelehnt")
    check(c.get("/api/explorer.php?quelle=online&fen=" + urllib.parse.quote("x' OR 1=1 --"))[0] == 400, "ungültige FEN abgelehnt")
    import gzip
    games = ["1-0\t2400\te4 e5 Nf3 Nc6 Bb5 a6", "1/2-1/2\t2500\te4 c5 Nf3 d6 d4 cxd4", "0-1\t2300\td4 Nf6 c4 e6",
             "1-0\t2200\te4 e5 Nf3 Nc6 Bc4 Bc5 O-O Nf6"]
    gz = tmp / "spiele.tsv.gz"
    with gzip.open(gz, "wt") as f:
        for i in range(40):
            f.write(games[i % 4] + "\n")
    sh(sys.executable, str(REPO / "tools/explorer_build.py"), "--meister", str(gz), "--online", str(gz), "--version", "test.1",
       "--min-version", pk["base"], "--meister-min", "1", "1", "--online-min", "20", "11", "--chunk-rows", "7", "--out", str(tmp / "daten"))
    dpkg = (tmp / "daten" / "schach-eroeffnungen-test.1.zip").read_bytes()
    st, html, _ = c.get("/?p=updates")
    st, html, _ = c.upload("/", {"csrf": csrf(html), "action": "upload"}, "schach-eroeffnungen-test.1.zip", dpkg)
    check("Datenpaket Eröffnungsdatenbank" in html and "Import starten" in html, "Datenpaket erkannt und geprüft")
    st, html, _ = c.post("/", {"csrf": csrf(html), "action": "apply", "name": "schach-eroeffnungen-test.1.zip"})
    check("unter „Daten“ importieren" in html, "Datenpaket lässt sich nicht als Update einspielen")
    st, html, _ = c.post("/", {"csrf": csrf(html), "action": "data_start", "name": "schach-eroeffnungen-test.1.zip"})
    check("Import läuft" in html, "Import gestartet")
    token = csrf(html)
    state = None
    for _ in range(50):
        st, body, _ = c.post("/", {"csrf": token, "action": "data_step"})
        state = json.loads(body)["state"]
        if state["next"] >= state["chunks"]:
            break
    check(state["chunks"] > 1 and state["next"] == state["chunks"], f"alle {state['chunks']} Blöcke importiert")
    check(json.loads(c.get(api)[1])["total"] == 0, "alte Daten bleiben bis zum Abschluss aktiv")
    st, body, _ = c.post("/", {"csrf": token, "action": "data_finish"})
    info = json.loads(body)["info"]
    check(st == 200 and info["version"] == "test.1", "Daten aktiviert")
    r = json.loads(c.get(api)[1])
    moves = {m["uci"]: m for m in r["moves"]}
    check(r["daten"] == "test.1" and r["total"] == 40 and moves["e2e4"]["white"] == 20 and moves["e2e4"]["draws"] == 10
          and moves["d2d4"]["black"] == 10, "Meister-Statistik der Grundstellung stimmt")
    fen_castle = "r1bqk1nr/pppp1ppp/2n5/2b1p3/2B1P3/5N2/PPPP1PPP/RNBQK2R w KQkq -"
    r = json.loads(c.get("/api/explorer.php?quelle=meister&fen=" + urllib.parse.quote(fen_castle + " 4 4"))[1])
    check([m["uci"] for m in r["moves"]] == ["e1g1"], "Rochade als e1g1, Halbzugzähler werden ignoriert")
    r = json.loads(c.get("/api/explorer.php?quelle=online&fen=" + urllib.parse.quote(start_fen))[1])
    check([m["uci"] for m in r["moves"]] == ["e2e4"], "Online-Quelle getrennt, seltene Züge ausgefiltert")
    st, html, _ = c.get("/?p=data")
    check("test.1" in html and "Eingespielt am" in html, "Datenstand im Admin sichtbar")
    # Manipuliertes Datenpaket
    zin = zipfile.ZipFile(io.BytesIO(dpkg))
    bad = io.BytesIO()
    with zipfile.ZipFile(bad, "w") as zout:
        for it in zin.infolist():
            d = zin.read(it.filename)
            if it.filename == "data/0001.tsv":
                d = d.replace(b"\t", b"\t9", 1)
            zout.writestr(it.filename, d)
    st, html, _ = c.get("/?p=updates")
    st, html, _ = c.upload("/", {"csrf": csrf(html), "action": "upload"}, "kaputt-daten.zip", bad.getvalue())
    st, html, _ = c.post("/", {"csrf": csrf(html), "action": "data_start", "name": "kaputt-daten.zip"})
    token = csrf(html)
    st, body, _ = c.post("/", {"csrf": token, "action": "data_step"})
    check(st == 500 and "Prüfsumme stimmt nicht" in body, "beschädigter Datenblock wird erkannt")
    st, html, _ = c.post("/", {"csrf": token, "action": "data_cancel"})
    check("Import abgebrochen" in html and json.loads(c.get(api)[1])["daten"] == "test.1", "Abbruch lässt alte Daten aktiv")

    print("Meine Partien (Schnittstelle)")
    st, html, _ = c.get("/")
    token = re.search(r'<meta name="csrf" content="([0-9a-f]+)"', html).group(1)
    def papi_url(url: str, body: dict, tok: str | None, cl: Client):
        h = {"Content-Type": "application/json"}
        if tok:
            h["X-CSRF-Token"] = tok
        st, b, _ = cl.req(url, json.dumps(body).encode(), h)
        return st, json.loads(b)
    def papi(body: dict, tok: str | None = token, cl: Client = c):
        h = {"Content-Type": "application/json"}
        if tok:
            h["X-CSRF-Token"] = tok
        st, b, _ = cl.req("/api/partien.php", json.dumps(body).encode(), h)
        return st, json.loads(b)
    check(Client(a.base).get("/api/partien.php?aktion=liste")[0] == 401, "Partien nur nach Anmeldung")
    check(papi({"aktion": "speichern"}, None)[0] == 403, "Speichern ohne CSRF-Token abgelehnt")
    pgn1 = '[White "Du"]\n[Black "Computer"]\n[Result "1-0"]\n\n1. e4 e5 (1... c5 2. Nf3) 2. Qh5 Nc6 3. Bc4 Nf6 4. Qxf7# 1-0\n'
    st, r = papi({"aktion": "speichern", "art": "analyse", "titel": "Schäfermatt <b>", "weiss": "Du", "schwarz": "Computer",
                  "ergebnis": "1-0", "eco": "c20", "eroeffnung": "Königsbauernspiel", "datum": "2026-12-06", "zuege": 4, "pgn": pgn1})
    check(st == 200 and r["id"] > 0 and r["partie"]["titel"] == "Schäfermatt <b>" and r["partie"]["eco"] == "C20", "Analyse gespeichert")
    pid = r["id"]
    st, r = papi({"aktion": "speichern", "id": pid, "art": "analyse", "titel": "Schäfermatt", "pgn": pgn1 + " ", "ergebnis": "xx", "datum": "2026-02-31"})
    check(st == 200 and r["id"] == pid and r["partie"]["ergebnis"] == "*" and r["partie"]["datum"] is None, "Überschreiben, ungültige Werte bereinigt")
    st, r = papi({"aktion": "speichern", "art": "spiel", "titel": "Laufend", "pgn": "1. d4 *", "laufend": True, "zuege": 1,
                  "stand": {"startFen": "x", "moves": ["d2d4"], "playerColor": "white", "level": 2, "time": "5+0", "clockWhite": 1000, "clockBlack": 2000}})
    sid = r["id"]
    check(st == 200 and r["partie"]["laufend"] is True and r["partie"]["stand"]["moves"] == ["d2d4"], "laufende Partie mit Spielstand gespeichert")
    check(papi({"aktion": "speichern", "art": "boese", "pgn": "1. e4"})[0] == 400, "unbekannte Art abgelehnt")
    check(papi({"aktion": "speichern", "art": "analyse", "pgn": "  "})[0] == 400, "leere Partie abgelehnt")
    check(papi({"aktion": "speichern", "id": 999999, "art": "analyse", "pgn": "1. e4"})[0] == 400, "Überschreiben einer gelöschten Partie gemeldet")
    imp = [{"titel": f"Import {i}", "weiss": "A", "schwarz": "B", "ergebnis": "1/2-1/2", "pgn": f"[Event \"T\"]\n\n1. c4 c5 {i}. *\n", "zuege": 1} for i in range(3)]
    st, r = papi({"aktion": "import", "partien": imp})
    check(st == 200 and r["importiert"] == 3, "drei Partien importiert")
    l = json.loads(c.get("/api/partien.php?aktion=liste")[1])
    check(l["gesamt"] == 5 and "pgn" not in l["partien"][0], "Liste ohne PGN, 5 Partien")
    l = json.loads(c.get("/api/partien.php?aktion=liste&art=import&ergebnis=1/2-1/2")[1])
    check(l["gesamt"] == 3, "Filter nach Art und Ergebnis")
    l = json.loads(c.get("/api/partien.php?aktion=liste&q=" + urllib.parse.quote("schäfer"))[1])
    check(l["gesamt"] == 1 and l["partien"][0]["id"] == pid, "Suche findet Titel")
    l = json.loads(c.get("/api/partien.php?aktion=liste&q=" + urllib.parse.quote("%"))[1])
    check(l["gesamt"] == 0, "Platzhalter in der Suche werden nicht ausgewertet")
    l = json.loads(c.get("/api/partien.php?aktion=liste&laufend=1")[1])
    check([p["id"] for p in l["partien"]] == [sid], "Filter laufende Partien")
    st, body, _ = c.get(f"/api/partien.php?aktion=laden&id={pid}")
    check(st == 200 and json.loads(body)["partie"]["pgn"].startswith('[White "Du"]'), "Partie laden mit Varianten-PGN")
    check(c.get("/api/partien.php?aktion=laden&id=999999")[0] == 404, "unbekannte Partie: 404")
    st, r = papi({"aktion": "umbenennen", "id": pid, "titel": "Neu benannt"})
    check(json.loads(c.get(f"/api/partien.php?aktion=laden&id={pid}")[1])["partie"]["titel"] == "Neu benannt", "umbenannt")
    st, body, _ = c.get(f"/api/partien.php?aktion=export&ids={pid},{sid}")
    check(st == 200 and body.count("[White") == 1 and "1. d4" in body and "(1... c5" in body, "Export der Auswahl als PGN")
    st, body, _ = c.get("/api/partien.php?aktion=export")
    check(body.count('[Event "T"]') == 3, "Export aller Partien")
    big = "".join(f'[Event "Turnier"]\n[White "S{i}"]\n[Black "T{i}"]\n\n1. e4 e5 *\n\n' for i in range(40000))
    st, r = papi({"aktion": "speichern", "art": "sammlung", "titel": "Turnier 2026", "zuege": 40000, "pgn": big})
    check(st == 200 and r["partie"]["art"] == "sammlung" and r["partie"]["zuege"] == 40000, f"Sammlung mit {len(big) >> 20} MB gespeichert")
    check(papi({"aktion": "speichern", "art": "analyse", "pgn": big})[0] == 400, "einzelne Partie über 2 MB abgelehnt")
    st, r = papi({"aktion": "loeschen_filter", "filter": {"art": "import", "q": "Import 1"}})
    check(r["geloescht"] == 1, "alle Treffer eines Filters löschen")
    st, r = papi({"aktion": "loeschen", "ids": [sid, 999999]})
    check(r["geloescht"] == 1, "Löschen")
    check(json.loads(c.get("/api/partien.php?aktion=liste")[1])["gesamt"] == 4, "noch 4 Partien (3 + Sammlung)")

    print("Mensch gegen Mensch (online)")
    def host(body: dict):
        return papi_url("/api/duell.php", body, token, c)
    def gast(t: str, body: dict, cl: Client):
        return papi_url("/api/duell.php", {"t": t, **body}, None, cl)
    st, r = host({"aktion": "erstellen", "farbe": "w", "modus": "ohne"})
    d1 = r["partie"]
    tok1 = d1["link"].split("?spiel=")[1]
    check(st == 200 and d1["meineFarbe"] == "w" and len(tok1) == 32, "Online-Partie mit Einladungslink angelegt")
    g = Client(a.base)
    st, html, _ = g.get("/?spiel=" + tok1)
    check(st == 200 and f'<meta name="gast" content="{tok1}">' in html and '<meta name="csrf"' not in html, "Gast öffnet den Link ohne Anmeldung")
    check(g.get("/?spiel=" + "0" * 32)[0] == 404, "falscher Link: 404")
    check(g.get("/api/partien.php?aktion=liste")[0] == 401 and g.get("/api/duell.php?aktion=liste")[0] == 401, "Gast sieht sonst nichts")
    st, body, _ = g.get("/api/duell.php?t=" + tok1)
    v = json.loads(body)["partie"]
    check(v["meineFarbe"] == "b" and v["id"] is None and "link" not in v and not v["gastBeigetreten"], "Gastsicht ohne interne Daten")
    check(gast(tok1, {"aktion": "ziehen", "uci": "e7e5"}, g)[0] == 400, "Gast muss erst beitreten")
    st, r = gast(tok1, {"aktion": "beitreten", "name": "Anna"}, g)
    check(st == 200 and r["partie"]["schwarz"] == "Anna", "Gast tritt mit Namen bei")
    st, r = gast(tok1, {"aktion": "ziehen", "uci": "e7e5"}, g)
    check(st == 400 and "nicht am Zug" in r["error"], "Zug außer der Reihe abgelehnt")
    st, r = host({"aktion": "ziehen", "id": d1["id"], "uci": "f2f3", "ply": 0})
    check(st == 200 and r["partie"]["zuege"] == ["f2f3"], "Betreiber zieht")
    st, r = gast(tok1, {"aktion": "ziehen", "uci": "e7e4"}, g)
    check(st == 400 and "nicht erlaubt" in r["error"], "illegaler Zug vom Server abgelehnt")
    st, r = gast(tok1, {"aktion": "ziehen", "uci": "e7e5", "ply": 0}, g)
    check(st == 400 and "geändert" in r["error"], "veraltete Stellung erkannt")
    gast(tok1, {"aktion": "ziehen", "uci": "e7e5", "ply": 1}, g)
    host({"aktion": "ziehen", "id": d1["id"], "uci": "g2g4"})
    st, r = gast(tok1, {"aktion": "ziehen", "uci": "d8h4"}, g)
    check(r["partie"]["status"] == "beendet" and r["partie"]["ergebnis"] == "0-1" and r["partie"]["grund"] == "matt", "Matt vom Server erkannt")
    check(host({"aktion": "ziehen", "id": d1["id"], "uci": "a2a3"})[0] == 400, "nach Partieende keine Züge mehr")

    st, r = host({"aktion": "erstellen", "farbe": "b", "modus": "uhr", "minuten": 1, "inkrement": 2})
    d2 = r["partie"]; tok2 = d2["link"].split("?spiel=")[1]
    gast(tok2, {"aktion": "beitreten", "name": "Bernd"}, g)
    gast(tok2, {"aktion": "ziehen", "uci": "e2e4"}, g)
    st, r = host({"aktion": "ziehen", "id": d2["id"], "uci": "e7e5"})
    check(r["partie"]["uhrLaeuft"] == "w" and r["partie"]["uhrWeiss"] <= 60000, "Uhr läuft ab dem zweiten Halbzug")
    gast(tok2, {"aktion": "ziehen", "uci": "g1f3"}, g)
    st, body, _ = c.get(f"/api/duell.php?id={d2['id']}")
    check(json.loads(body)["partie"]["uhrWeiss"] > 60000, "Inkrement gutgeschrieben")
    sh("sudo", "-n", "mysql", a.db_name, "-e", f"UPDATE duell SET zug_zeit = zug_zeit - 70000 WHERE id = {d2['id']}")
    st, body, _ = g.get("/api/duell.php?t=" + tok2)
    v = json.loads(body)["partie"]
    check(v["status"] == "beendet" and v["grund"] == "zeit" and v["ergebnis"] == "1-0", "Zeitüberschreitung vom Server erkannt")

    st, r = host({"aktion": "erstellen", "farbe": "zufall", "modus": "fern", "tage": 1})
    d3 = r["partie"]; tok3 = d3["link"].split("?spiel=")[1]
    check(r["partie"]["modus"] == "fern" and r["partie"]["tage"] == 1, "Fernschachpartie angelegt")
    check(gast(tok3, {"aktion": "beitreten", "name": "Carla", "email": "keine-mail"}, g)[0] == 400, "ungültige E-Mail abgelehnt")
    gast(tok3, {"aktion": "beitreten", "name": "Carla", "email": "carla@example.org"}, g)
    st, r = host({"aktion": "remis", "id": d3["id"], "was": "anbieten"})
    check(r["partie"]["remis"] == d3["meineFarbe"], "Remis angeboten")
    st, r = gast(tok3, {"aktion": "remis", "was": "annehmen"}, g)
    check(r["partie"]["ergebnis"] == "1/2-1/2" and r["partie"]["grund"] == "remis", "Remis angenommen")

    st, r = host({"aktion": "erstellen", "farbe": "w", "modus": "fern", "tage": 2})
    d4 = r["partie"]; tok4 = d4["link"].split("?spiel=")[1]
    gast(tok4, {"aktion": "beitreten", "name": "Dirk"}, g)
    host({"aktion": "ziehen", "id": d4["id"], "uci": "d2d4"})
    st, r = gast(tok4, {"aktion": "ziehen", "uci": "d7d5"}, g)
    check(r["partie"]["frist"] and r["partie"]["frist"] - r["partie"]["serverZeit"] > 47 * 3600000, "Frist von 2 Tagen läuft")
    sh("sudo", "-n", "mysql", a.db_name, "-e", f"UPDATE duell SET zug_zeit = zug_zeit - 3 * 86400000 WHERE id = {d4['id']}")
    v = json.loads(c.get(f"/api/duell.php?id={d4['id']}")[1])["partie"]
    check(v["grund"] == "frist" and v["ergebnis"] == "0-1", "Fristüberschreitung im Fernschach")
    st, r = host({"aktion": "erstellen", "farbe": "w", "modus": "ohne"})
    d5 = r["partie"]
    st, r = gast(d5["link"].split("?spiel=")[1], {"aktion": "beitreten", "name": "Eva"}, g)
    st, r = gast(d5["link"].split("?spiel=")[1], {"aktion": "aufgeben"}, g)
    check(r["partie"]["ergebnis"] == "1-0" and r["partie"]["grund"] == "aufgabe", "Gast gibt auf")
    l = json.loads(c.get("/api/duell.php?aktion=liste")[1])["partien"]
    check(len(l) == 5 and all(x["status"] == "beendet" for x in l), "Übersicht aller Online-Partien")
    host({"aktion": "loeschen", "id": d5["id"]})
    check(g.get("/api/duell.php?t=" + d5["link"].split("?spiel=")[1])[0] == 404, "gelöschte Partie: Link ungültig")
    check(host({"aktion": "erstellen", "modus": "fern", "tage": 4})[0] == 400, "ungültige Frist abgelehnt")

    print("Quelltext")
    st, body, _ = c.get("/?p=quelltext")
    check(st == 200 and body.startswith("PK"), "Quelltext-ZIP nach Anmeldung herunterladbar")
    check(c.get("/quelltext/schach-plattform-quelltext.zip")[0] == 403, "Quelltext-Ordner direkt gesperrt")

    print("Abmelden und angemeldet bleiben")
    def login(cl: Client, remember: bool) -> str:
        st, html, _ = cl.get("/")
        f = {"csrf": csrf(html), "action": "login", "password": "Springer-e4-2026"}
        if remember:
            f["remember"] = "1"
        return cl.post("/", f)[1]
    c3 = Client(a.base)
    login(c3, False)
    st, html, _ = c3.get("/?p=abmelden")
    check("Diese Schachplattform ist privat" in html and c3.get("/api/status.php")[0] == 401, "Abmelden beendet die Sitzung")
    c4 = Client(a.base)
    check('id="app"' in login(c4, True), "Anmeldung mit „angemeldet bleiben“")
    tok = [k for k in c4.jar if k.name == "schach_merken"]
    check(len(tok) == 1 and tok[0].expires and tok[0].expires - __import__("time").time() > 29 * 86400, "Cookie gilt 30 Tage")
    for k in list(c4.jar):
        if k.name == "schach_sitzung":
            c4.jar.clear(k.domain, k.path, k.name)
    st, html, _ = c4.get("/")
    check('id="app"' in html, "nach Browser-Neustart (ohne Sitzung) weiter angemeldet")
    rows = sh("sudo", "-n", "mysql", "-N", a.db_name, "-e", "SELECT COUNT(*), MIN(LENGTH(token_hash)) FROM anmelde_token")
    check(rows.split() == ["1", "64"], "Token nur als Hash gespeichert")
    st, html, _ = c.get("/?p=anmeldung")
    check("auf <strong>1</strong> Gerät" in html, "Verwaltung zeigt angemeldete Geräte")
    st, html, _ = c.post("/", {"csrf": csrf(html), "action": "logout_all"})
    check("Diese Schachplattform ist privat" in html, "überall abmelden meldet auch dieses Gerät ab")
    check("Diese Schachplattform ist privat" in c4.get("/")[1], "anderes Gerät mit „angemeldet bleiben“ abgemeldet")
    rows = sh("sudo", "-n", "mysql", "-N", a.db_name, "-e", "SELECT COUNT(*) FROM anmelde_token")
    check(rows.strip() == "0", "alle Tokens gelöscht")
    login(c, False)
    login(c3, False)
    st, html, _ = c.get("/?p=anmeldung")
    st, html, _ = c.post("/", {"csrf": csrf(html), "action": "password", "old": "Springer-e4-2026", "new": "Laeufer-c4-2026", "new2": "Laeufer-c4-2026"})
    check("Passwort geändert" in html, "Passwort geändert")
    check("Diese Schachplattform ist privat" in c3.get("/")[1], "Passwortwechsel meldet andere Geräte ab")
    st, html, _ = c.get("/?p=anmeldung")
    st, html, _ = c.post("/", {"csrf": csrf(html), "action": "password", "old": "Laeufer-c4-2026", "new": "Springer-e4-2026", "new2": "Springer-e4-2026"})
    check("Passwort geändert" in html, "eigene Sitzung bleibt, Passwort zurückgesetzt")
    reset = web / "_intern/passwort-neu.txt"
    sh("sudo", "-n", "sh", "-c", f"echo 'Turm-h1-Neu-2026' > {reset} && chown www-data {reset}")
    c5 = Client(a.base)
    st, html, _ = c5.get("/")
    check("ist jetzt aktiv" in html and not reset.exists(), "Passwort per FTP-Datei zurückgesetzt, Datei gelöscht")
    check("Diese Schachplattform ist privat" in c.get("/")[1], "Zurücksetzen meldet alle Geräte ab")
    st, html, _ = c5.post("/", {"csrf": csrf(html), "action": "login", "password": "Turm-h1-Neu-2026"})
    check('id="app"' in html, "Anmeldung mit dem neuen Passwort")
    sh("sudo", "-n", "sh", "-c", f"echo 'Springer-e4-2026' > {reset} && chown www-data {reset}")
    c5.get("/?p=abmelden")
    login(c, False)

    print("Protokoll")
    st, html, _ = c.get("/?p=log")
    check(html.count("<tr") >= 4, "Protokoll enthält Einträge")

    shutil.rmtree(tmp, ignore_errors=True)
    print(f"\nAlle {ok_count} Prüfungen bestanden.")


if __name__ == "__main__":
    main()
