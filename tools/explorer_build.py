#!/usr/bin/env python3
"""
Baut das Datenpaket der Eröffnungsdatenbank aus Partielisten.

Eingabe: TSV.gz-Dateien mit einer Partie je Zeile: Ergebnis<TAB>Elo-Schnitt<TAB>SAN-Züge (Leerzeichen-getrennt),
wie sie daten/hole_daten.py erzeugt.

  python3 tools/explorer_build.py --meister meister.tsv.gz --online online.tsv.gz --version 2026.12

Ergebnis: dist/schach-eroeffnungen-<version>.zip (+ .sha256), Paket-Typ "data".
Benötigt python-chess.
"""
import argparse
import gzip
import hashlib
import io
import json
import os
import struct
import sys
import tempfile
import time
import zipfile
from collections import defaultdict
from datetime import datetime, timezone
from multiprocessing import Pool
from pathlib import Path

import chess

ROOT = Path(__file__).resolve().parent.parent
APP_ID = "schach-plattform"
BUCKETS = 64
REC = struct.Struct(">q5sBH")  # pos_key, uci, Ergebnis (0 Weiß, 1 remis, 2 Schwarz), Elo-Schnitt
RESULT = {"1-0": 0, "1/2-1/2": 1, "0-1": 2}
CHUNK_ROWS = 50_000
MAX_PLIES = 40


def de(n: int) -> str:
    return f"{n:,}".replace(",", ".")


def pos_key(board: chess.Board) -> int:
    # Erste vier FEN-Felder; en passant nur, wenn tatsächlich schlagbar (wie chessops makeFen).
    epd = board.epd()
    return int.from_bytes(hashlib.sha1(epd.encode()).digest()[:8], "big", signed=True)


def work(lines):
    out = [bytearray() for _ in range(BUCKETS)]
    bad = 0
    for line in lines:
        try:
            res, elo, sans = line.rstrip("\n").split("\t", 2)
            r = RESULT[res]
            e = max(0, min(65535, int(elo)))
            board = chess.Board()
            for san in sans.split()[:MAX_PLIES]:
                k = pos_key(board)
                mv = board.parse_san(san.rstrip("?!"))
                if not mv:
                    break  # Nullzug ("--") in manchen PGN-Quellen: Partie hier beenden
                out[k & (BUCKETS - 1)] += REC.pack(k, mv.uci().ljust(5).encode(), r, e)
                board.push(mv)
        except (ValueError, KeyError):
            bad += 1  # Partie bis zum Fehler übernommen
    return [bytes(b) for b in out], len(lines), bad


def batches(path, size=2000):
    with gzip.open(path, "rt", encoding="utf-8") as f:
        batch = []
        for line in f:
            batch.append(line)
            if len(batch) >= size:
                yield batch
                batch = []
        if batch:
            yield batch


def collect(path, tmp, label):
    files = [open(tmp / f"{label}_{i:02d}.bin", "wb") for i in range(BUCKETS)]
    games = bad = 0
    t0 = time.time()
    with Pool(os.cpu_count()) as pool:
        for bufs, n, b in pool.imap_unordered(work, batches(path), chunksize=4):
            for f, buf in zip(files, bufs):
                f.write(buf)
            games += n
            bad += b
            if games % 200_000 < 2000:
                print(f"  {label}: {games:,} Partien ({time.time() - t0:.0f} s)", flush=True)
    for f in files:
        f.close()
    print(f"  {label}: {games:,} Partien, {bad} mit Fehlern", flush=True)
    return games


def aggregate(tmp, label, source, min_pos, min_move):
    rows = []
    for i in range(BUCKETS):
        p = tmp / f"{label}_{i:02d}.bin"
        data = p.read_bytes()
        p.unlink()
        agg = defaultdict(lambda: [0, 0, 0, 0])  # (key, uci) -> w, d, b, elo-summe
        for k, u, r, e in REC.iter_unpack(data):
            a = agg[(k, u)]
            a[r] += 1
            a[3] += e
        del data
        totals = defaultdict(int)
        for (k, _), a in agg.items():
            totals[k] += a[0] + a[1] + a[2]
        for (k, u), a in agg.items():
            n = a[0] + a[1] + a[2]
            if totals[k] >= min_pos and n >= min_move:
                rows.append((source, k, u.decode().strip(), a[0], a[1], a[2], a[3] // n))
    rows.sort()
    return rows


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--meister")
    ap.add_argument("--online")
    ap.add_argument("--version", required=True)
    ap.add_argument("--min-version", default="0.4.0")
    ap.add_argument("--meister-min", type=int, nargs=2, default=[3, 1], metavar=("STELLUNG", "ZUG"))
    ap.add_argument("--online-min", type=int, nargs=2, default=[20, 3], metavar=("STELLUNG", "ZUG"))
    ap.add_argument("--meister-quelle", default="The Week in Chess (theweekinchess.com), Turnierpartien, beide Elo ≥ 2200")
    ap.add_argument("--online-quelle", default="Lichess-Datenbank (database.lichess.org, CC0), gewertete Partien ab Blitz, Elo-Schnitt ≥ 1600")
    ap.add_argument("--out", default=str(ROOT / "dist"))
    ap.add_argument("--chunk-rows", type=int, default=CHUNK_ROWS)
    a = ap.parse_args()

    rows, sources, games = [], {}, {}
    with tempfile.TemporaryDirectory(prefix="explorer_") as td:
        tmp = Path(td)
        for label, src, path, mins, desc in (("Meister", 1, a.meister, a.meister_min, a.meister_quelle),
                                             ("Online", 2, a.online, a.online_min, a.online_quelle)):
            if not path:
                continue
            print(f"{label}: {path}", flush=True)
            games[label] = collect(path, tmp, label)
            r = aggregate(tmp, label, src, *mins)
            print(f"  {label}: {len(r):,} Einträge", flush=True)
            rows += r
            sources[label] = f"{desc}; {de(games[label])} Partien"
    if not rows:
        sys.exit("Keine Daten.")

    out = Path(a.out)
    out.mkdir(parents=True, exist_ok=True)
    zpath = out / f"schach-eroeffnungen-{a.version}.zip"
    chunks = []
    with zipfile.ZipFile(zpath, "w", zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        for i in range(0, len(rows), a.chunk_rows):
            part = rows[i:i + a.chunk_rows]
            buf = io.StringIO()
            for r in part:
                buf.write("\t".join(map(str, r)) + "\n")
            data = buf.getvalue().encode()
            name = f"data/{len(chunks) + 1:04d}.tsv"
            z.writestr(name, data)
            chunks.append({"name": name, "rows": len(part), "sha256": hashlib.sha256(data).hexdigest()})
        manifest = {
            "format": 1, "app": APP_ID, "type": "data", "dataset": "eroeffnungen",
            "version": a.version, "min_version": a.min_version,
            "created": datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"),
            "rows": len(rows), "chunks": chunks, "sources": sources,
        }
        z.writestr("manifest.json", json.dumps(manifest, ensure_ascii=False, indent=1))
        info = [f"# Eröffnungsdatenbank, Datenstand {a.version}", ""]
        info += [f"- {k}: {v}" for k, v in sources.items()]
        info += ["", f"{de(len(rows))} Einträge (Stellung + Zug) in {len(chunks)} Blöcken.",
                 f"Erfasst werden die ersten {MAX_PLIES // 2} Züge jeder Partie."]
        z.writestr("CHANGELOG.md", "\n".join(info) + "\n")
    digest = hashlib.sha256(zpath.read_bytes()).hexdigest()
    (out / (zpath.name + ".sha256")).write_text(f"{digest}  {zpath.name}\n")
    print(f"{zpath} ({zpath.stat().st_size / 1e6:.1f} MB), {len(rows):,} Einträge, SHA-256 {digest}")


if __name__ == "__main__":
    main()
