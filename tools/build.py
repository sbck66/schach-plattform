#!/usr/bin/env python3
"""
Baut Installations- und Update-Pakete der Schachplattform.

  python3 tools/build.py install
      -> dist/schach-install-<version>.zip   (Ordner "schach" zum Hochladen per FTP)

  python3 tools/build.py update --since <git-ref> [--full]
      -> dist/schach-update-<version>.zip    (zum Einspielen im Admin-Bereich)
         Enthält alle Dateien, die sich seit <git-ref> geändert haben (mit --full: alle),
         und eine Löschliste für Dateien, die es nicht mehr gibt.

Die Version steht in src/schach/_intern/VERSION. Die Änderungen für das Paket
kommen aus dem passenden Abschnitt "## <version>" in CHANGELOG.md.
"""
from __future__ import annotations

import argparse
import datetime as dt
import hashlib
import json
import re
import subprocess
import sys
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
SRC = "src/schach"
DIST = ROOT / "dist"
APP_ID = "schach-plattform"

# Diese Pfade landen nie in einem Update-Paket (relativ zu src/schach).
NEVER_IN_UPDATE = (
    "_intern/config.php",
    "_intern/maintenance.flag",
    "_intern/update.lock",
    "_intern/updates/",
    "_intern/backups/",
    "_intern/staging/",
    "_intern/sitzungen/",
    "_intern/passwort-neu.txt",
)
NEVER_IN_INSTALL = ("_intern/config.php", "_intern/maintenance.flag", "_intern/update.lock", "_intern/staging/",
                    "_intern/sitzungen/", "_intern/passwort-neu.txt")


def git(*args: str, binary: bool = False):
    out = subprocess.run(["git", *args], cwd=ROOT, check=True, capture_output=True)
    return out.stdout if binary else out.stdout.decode()


def excluded(rel: str, rules: tuple[str, ...], allow_gitkeep: bool) -> bool:
    for r in rules:
        if rel == r or (r.endswith("/") and rel.startswith(r)):
            return not (allow_gitkeep and rel.endswith("/.gitkeep"))
    return False


def current_files() -> dict[str, bytes]:
    """Alle von git verfolgten Dateien unter src/schach, Inhalt aus dem Arbeitsverzeichnis."""
    files = {}
    for line in git("ls-files", "-z", SRC).split("\0"):
        if not line:
            continue
        p = ROOT / line
        if p.is_file():
            files[line[len(SRC) + 1:]] = p.read_bytes()
    return files


SOURCE_ZIP = "quelltext/schach-plattform-quelltext.zip"


def source_zip() -> bytes:
    """Quelltext des aktuellen Commits als ZIP (GPL: Quelltext zum Download anbieten).
    Gebaute Dateien (assets/) und die Engine-Binärdateien sind nicht enthalten."""
    if git("status", "--porcelain", "--untracked-files=no").strip():
        print("Warnung: nicht committete Änderungen sind nicht im Quelltext-ZIP enthalten.", file=sys.stderr)
    return git("archive", "--format=zip", "--prefix=schach-plattform/", "HEAD", "--", ".",
               f":(exclude){SRC}/assets", f":(exclude){SRC}/engine", f":(exclude){SRC}/app.html", binary=True)


def files_at(ref: str) -> dict[str, bytes]:
    files = {}
    for line in git("ls-tree", "-r", "-z", "--name-only", ref, "--", SRC).split("\0"):
        if line:
            files[line[len(SRC) + 1:]] = git("show", f"{ref}:{line}", binary=True)
    return files


def version_of(files: dict[str, bytes]) -> str:
    v = files.get("_intern/VERSION", b"").decode().strip()
    if not re.fullmatch(r"\d+\.\d+\.\d+", v):
        sys.exit(f"Ungültige oder fehlende Version: {v!r}")
    return v


def vtuple(v: str) -> tuple[int, ...]:
    return tuple(int(x) for x in v.split("."))


def changelog_for(version: str) -> str:
    path = ROOT / "CHANGELOG.md"
    if not path.exists():
        return ""
    text = path.read_text(encoding="utf-8")
    m = re.search(rf"^## \[?{re.escape(version)}\]?.*?(?=^## |\Z)", text, re.S | re.M)
    return m.group(0).strip() + "\n" if m else ""


def backup_tables(new_migrations: list[str], files: dict[str, bytes]) -> list[str]:
    tables: list[str] = []
    for rel in new_migrations:
        for line in files[rel].decode().splitlines():
            m = re.match(r"--\s*backup_tables:\s*(.+)", line.strip())
            if m:
                tables += [t.strip() for t in m.group(1).split(",") if t.strip()]
    return sorted(set(tables))


def sha256(b: bytes) -> str:
    return hashlib.sha256(b).hexdigest()


def write_checksum(path: Path) -> str:
    h = sha256(path.read_bytes())
    path.with_suffix(".zip.sha256").write_text(f"{h}  {path.name}\n")
    return h


def build_install() -> Path:
    files = current_files()
    files[SOURCE_ZIP] = source_zip()
    version = version_of(files)
    DIST.mkdir(exist_ok=True)
    out = DIST / f"schach-install-{version}.zip"
    with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        for rel in sorted(files):
            if not excluded(rel, NEVER_IN_INSTALL, allow_gitkeep=True):
                z.writestr(f"schach/{rel}", files[rel])
    return out


def build_update(since: str, full: bool) -> Path:
    now = current_files()
    now[SOURCE_ZIP] = source_zip()
    old = files_at(since)
    version, min_version = version_of(now), version_of(old)
    if vtuple(version) <= vtuple(min_version):
        sys.exit(f"Version {version} muss größer sein als {min_version} (Stand {since}). VERSION erhöhen!")

    def keep(rel: str) -> bool:
        return not excluded(rel, NEVER_IN_UPDATE, allow_gitkeep=False) and not rel.endswith(".gitkeep")

    changed = sorted(r for r in now if keep(r) and (full or old.get(r) != now[r]))
    deleted = sorted(r for r in old if keep(r) and r not in now)
    new_migrations = [r for r in changed if r.startswith("_intern/migrations/") and r not in old and r.endswith(".sql") and not r.endswith(".down.sql")]

    manifest = {
        "format": 1,
        "app": APP_ID,
        "type": "update",
        "version": version,
        "min_version": min_version,
        "created": dt.datetime.now(dt.timezone.utc).isoformat(timespec="seconds"),
        "files": {r: sha256(now[r]) for r in changed},
        "delete": deleted,
        "backup_tables": backup_tables(new_migrations, now),
    }
    DIST.mkdir(exist_ok=True)
    out = DIST / f"schach-update-{version}.zip"
    with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        z.writestr("manifest.json", json.dumps(manifest, indent=2, ensure_ascii=False))
        cl = changelog_for(version)
        if cl:
            z.writestr("CHANGELOG.md", cl)
        for r in changed:
            z.writestr(f"files/{r}", now[r])
    print(f"{len(changed)} Dateien, {len(deleted)} zu löschen, Mindestversion {min_version}")
    return out


def main() -> None:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    sub = ap.add_subparsers(dest="cmd", required=True)
    sub.add_parser("install")
    up = sub.add_parser("update")
    up.add_argument("--since", required=True, help="Git-Tag oder Commit des zuletzt ausgelieferten Stands, z. B. v0.1.0")
    up.add_argument("--full", action="store_true", help="Alle Dateien ins Paket statt nur geänderte")
    a = ap.parse_args()

    out = build_install() if a.cmd == "install" else build_update(a.since, a.full)
    h = write_checksum(out)
    print(f"{out.relative_to(ROOT)}\nSHA-256: {h}")


if __name__ == "__main__":
    main()
