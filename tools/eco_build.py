#!/usr/bin/env python3
"""
Erzeugt web/src/data/eroeffnungen.json aus den Eröffnungslisten von
github.com/lichess-org/chess-openings (a.tsv … e.tsv, CC0).

  python3 tools/eco_build.py pfad/a.tsv pfad/b.tsv ...

Format: Liste von [ECO, deutscher Name, englischer Name, SAN-Zugfolge, EPD der Endstellung].
"""
import csv
import json
import sys
from pathlib import Path

import chess

sys.path.insert(0, str(Path(__file__).resolve().parent))
from eco_de import translate  # noqa: E402

OUT = Path(__file__).resolve().parent.parent / "web/src/data/eroeffnungen.json"

rows = []
for path in sys.argv[1:]:
    with open(path, encoding="utf-8") as f:
        for r in csv.DictReader(f, delimiter="\t"):
            board = chess.Board()
            sans = []
            for tok in r["pgn"].split():
                if tok.endswith("."):
                    continue
                board.push_san(tok)
                sans.append(tok)
            rows.append([r["eco"], translate(r["name"]), r["name"], " ".join(sans), board.epd()])
rows.sort(key=lambda x: (x[0], len(x[3]), x[1]))
OUT.write_text(json.dumps(rows, ensure_ascii=False, separators=(",", ":")) + "\n", encoding="utf-8")
print(f"{len(rows)} Eröffnungen -> {OUT}")
