#!/usr/bin/env python3
"""
Lädt freie Partiesammlungen für die Eröffnungsdatenbank der Schachplattform herunter
und behält nur, was gebraucht wird (Ergebnis, Elo-Schnitt, die ersten 30 Züge).

  python3 hole_daten.py online    # Lichess-Datenbank (CC0), Blitz/Rapid/Klassisch, Elo-Schnitt >= 1600
  python3 hole_daten.py meister   # The Week in Chess, Turnierpartien mit beiden Elo >= 2200

Ergebnis: online.tsv.gz bzw. meister.tsv.gz im selben Ordner.
Nur Python-Standardbibliothek; für Lichess wird das Programm "zstd" benötigt
(macOS: brew install zstd) oder das Python-Paket "zstandard".
"""
import gzip
import io
import os
import re
import shutil
import subprocess
import sys
import time
import urllib.request
import zipfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
MAX_PLIES = 60
UA = {"User-Agent": "schach-eroeffnungsdaten/1.0"}

HDR = re.compile(r'^\[(\w+) "(.*)"\]\s*$')
COMMENT = re.compile(r"\{[^}]*\}|\([^()]*\)|\$\d+|;[^\n]*")
MOVENO = re.compile(r"\d+\.(\.\.)?")
RESULTS = {"1-0", "0-1", "1/2-1/2"}


def games(lines):
    """Zerlegt einen PGN-Zeilenstrom in (Header-Dict, Zugtext)."""
    headers, moves, in_moves = {}, [], False
    for raw in lines:
        line = raw.rstrip("\r\n")
        m = HDR.match(line)
        if m:
            if in_moves:
                yield headers, " ".join(moves)
                headers, moves, in_moves = {}, [], False
            headers[m.group(1)] = m.group(2)
        elif line.strip():
            in_moves = True
            moves.append(line)
    if headers:
        yield headers, " ".join(moves)


def trim(movetext):
    text = movetext
    for _ in range(3):  # verschachtelte Varianten
        text = COMMENT.sub(" ", text)
    toks = [t for t in MOVENO.sub(" ", text).split() if t not in RESULTS and t != "*"]
    return " ".join(toks[:MAX_PLIES])


def elo(h, key):
    try:
        return int(h.get(key, "0"))
    except ValueError:
        return 0


def write_game(out, h, movetext):
    res = h.get("Result")
    if res not in RESULTS:
        return False
    sans = trim(movetext)
    if not sans:
        return False
    avg = (elo(h, "WhiteElo") + elo(h, "BlackElo")) // 2
    out.write(f"{res}\t{avg}\t{sans}\n")
    return True


def online(limit=2_000_000):
    lst = urllib.request.urlopen(urllib.request.Request("https://database.lichess.org/standard/list.txt", headers=UA)).read().decode()
    urls = sorted(u.strip() for u in lst.split() if u.strip().endswith(".pgn.zst"))
    url = urls[-2] if len(urls) > 1 else urls[-1]  # vorletzter Monat (sicher vollständig)
    print("Quelle:", url, flush=True)
    if shutil.which("zstd"):
        curl = subprocess.Popen(["curl", "-sL", "-A", UA["User-Agent"], url], stdout=subprocess.PIPE)
        z = subprocess.Popen(["zstd", "-dc"], stdin=curl.stdout, stdout=subprocess.PIPE)
        stream = io.TextIOWrapper(z.stdout, encoding="utf-8", errors="replace")
    else:
        import zstandard  # pip3 install zstandard
        resp = urllib.request.urlopen(urllib.request.Request(url, headers=UA))
        stream = io.TextIOWrapper(zstandard.ZstdDecompressor().stream_reader(resp), encoding="utf-8", errors="replace")
    kept = seen = 0
    t0 = time.time()
    with gzip.open(HERE / "online.tsv.gz.tmp", "wt", encoding="utf-8") as out:
        for h, mv in games(stream):
            seen += 1
            ev = h.get("Event", "")
            if not ev.startswith("Rated") or any(x in ev for x in ("Bullet", "Correspondence")):
                continue
            if h.get("Variant", "Standard") != "Standard" or "FEN" in h:
                continue
            w, b = elo(h, "WhiteElo"), elo(h, "BlackElo")
            if min(w, b) < 1400 or (w + b) // 2 < 1600:
                continue
            if write_game(out, h, mv):
                kept += 1
                if kept % 100_000 == 0:
                    print(f"  {kept:,} Partien behalten ({seen:,} gelesen, {time.time() - t0:.0f} s)", flush=True)
                if kept >= limit:
                    break
    (HERE / "online.tsv.gz.tmp").rename(HERE / "online.tsv.gz")
    print(f"Fertig: {kept:,} Partien in online.tsv.gz", flush=True)
    os._exit(0)  # laufenden Download sofort beenden


def meister(first=920):
    def exists(n):
        req = urllib.request.Request(f"https://theweekinchess.com/zips/twic{n}g.zip", headers=UA, method="HEAD")
        try:
            return urllib.request.urlopen(req, timeout=30).status == 200
        except Exception:
            return False

    hi = 1600
    while exists(hi + 50):
        hi += 50
    while exists(hi + 1):
        hi += 1
    print(f"Ausgaben {first} bis {hi}", flush=True)
    kept = 0
    with gzip.open(HERE / "meister.tsv.gz.tmp", "wt", encoding="utf-8") as out:
        for n in range(first, hi + 1):
            url = f"https://theweekinchess.com/zips/twic{n}g.zip"
            try:
                data = urllib.request.urlopen(urllib.request.Request(url, headers=UA), timeout=60).read()
                zf = zipfile.ZipFile(io.BytesIO(data))
            except Exception as e:
                print(f"  Ausgabe {n} übersprungen: {e}", flush=True)
                continue
            for name in zf.namelist():
                if not name.lower().endswith(".pgn"):
                    continue
                text = zf.read(name).decode("latin-1")
                for h, mv in games(text.splitlines()):
                    if min(elo(h, "WhiteElo"), elo(h, "BlackElo")) < 2200 or "FEN" in h:
                        continue
                    if write_game(out, h, mv):
                        kept += 1
            if n % 25 == 0:
                print(f"  bis Ausgabe {n}: {kept:,} Partien", flush=True)
            time.sleep(0.3)  # Server schonen
    (HERE / "meister.tsv.gz.tmp").rename(HERE / "meister.tsv.gz")
    print(f"Fertig: {kept:,} Partien in meister.tsv.gz", flush=True)


if __name__ == "__main__":
    {"online": online, "meister": meister}[sys.argv[1]]()
