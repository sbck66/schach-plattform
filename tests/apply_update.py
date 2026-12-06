#!/usr/bin/env python3
"""Spielt ein Update-Paket über den Admin-Bereich ein (wie ein Mensch im Browser).

  python3 tests/apply_update.py --base http://localhost/schach --password ... dist/schach-update-0.2.0.zip
"""
import argparse
import re
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from e2e import Client, csrf  # noqa: E402

ap = argparse.ArgumentParser()
ap.add_argument("--base", required=True)
ap.add_argument("--password", required=True)
ap.add_argument("package")
a = ap.parse_args()
pkg = Path(a.package)
c = Client(a.base)
# ab 2.0 meldet man sich auf der Startseite an, die Verwaltung liegt unter ?p=…
st, html, _ = c.get("/")
st, html, _ = c.post("/", {"csrf": csrf(html), "action": "login", "password": a.password})
st, html, _ = c.get("/?p=updates")
assert "Installierte Version" in html or "Update" in html, "Anmeldung fehlgeschlagen"
st, html, _ = c.upload("/?p=updates", {"csrf": csrf(html), "action": "upload"}, pkg.name, pkg.read_bytes())
errors = re.findall(r'class="meldung fehler">([^<]+)', html)
if errors:
    sys.exit("Paket abgelehnt: " + " | ".join(errors))
st, html, _ = c.post("/?p=updates", {"csrf": csrf(html), "action": "apply", "name": pkg.name})
msg = re.findall(r'class="meldung (?:ok|fehler)">([^<]+)', html)
print(" | ".join(msg))
sys.exit(0 if "erfolgreich" in html else 1)
