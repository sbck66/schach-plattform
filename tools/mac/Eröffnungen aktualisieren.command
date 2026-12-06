#!/bin/bash
# Baut ein neues Datenpaket für die Eröffnungsdatenbank (Doppelklick im Finder).
#
#  1. Lichess-Partien des vorletzten Monats laden (online.tsv.gz)
#  2. Meisterpartien aus „The Week in Chess“ laden (meister.tsv.gz)
#  3. Datenpaket bauen: Datenpakete/schach-eroeffnungen-JJJJ.MM.zip
#
# Danach: ZIP per FTP nach schach/_intern/updates/ laden und in der Verwaltung unter „Daten“ importieren.
# Die Datei liegt im Ordner „schach“; die Programme liegen daneben in „werkzeuge“.

cd "$(dirname "$0")" || exit 1
ORDNER="$(pwd)"
W="$ORDNER/werkzeuge"
AUSGABE="$ORDNER/Datenpakete"
VENV="$ORDNER/venv"
VERSION="$(date +%Y.%m)"
PROTOKOLL="$W/protokoll-$VERSION.txt"

fertig() {
  echo
  read -r -p "Zum Schließen Enter drücken … " _
  exit "${1:-0}"
}
fehler() {
  echo
  echo "FEHLER: $1"
  echo "Details stehen in: $PROTOKOLL"
  osascript -e 'display notification "Datenpaket fehlgeschlagen" with title "Schach"' 2>/dev/null
  fertig 1
}
schritt() {
  echo
  echo "=== $1 ($(date +%H:%M)) ==="
  echo "=== $1 ($(date '+%d.%m.%Y %H:%M')) ===" >> "$PROTOKOLL"
}

clear
echo "Eröffnungsdatenbank aktualisieren – Datenpaket $VERSION"
echo "Ordner: $ORDNER"
echo
echo "Das dauert insgesamt etwa 2 bis 3 Stunden. Der Mac darf in der Zeit nicht ausgeschaltet werden,"
echo "der Ruhezustand wird automatisch verhindert. Du kannst das Fenster nebenher offen lassen."

[ -f "$W/hole_daten.py" ] && [ -f "$W/explorer_build.py" ] || { echo "Ordner „werkzeuge“ fehlt oder ist unvollständig."; fertig 1; }
mkdir -p "$AUSGABE"
: >> "$PROTOKOLL"

# Ruhezustand verhindern, solange dieses Fenster arbeitet
caffeinate -dimsu -w $$ &

# ---------- Python vorbereiten ----------
schritt "Python prüfen"
if [ ! -x "$VENV/bin/python3" ]; then
  echo "Lege eine Python-Umgebung an (einmalig) …"
  python3 -m venv "$VENV" >> "$PROTOKOLL" 2>&1 || fehler "Python 3 fehlt. Bitte von python.org installieren."
fi
PY="$VENV/bin/python3"
if ! "$PY" -c "import chess" 2>/dev/null; then
  echo "Installiere python-chess (einmalig) …"
  "$PY" -m pip install --quiet chess >> "$PROTOKOLL" 2>&1 || fehler "python-chess ließ sich nicht installieren."
fi
if ! command -v zstd >/dev/null && ! "$PY" -c "import zstandard" 2>/dev/null; then
  echo "Installiere zstandard (einmalig) …"
  "$PY" -m pip install --quiet zstandard >> "$PROTOKOLL" 2>&1 || fehler "zstandard ließ sich nicht installieren."
fi
echo "ok"

# ---------- Vorhandene Downloads wiederverwenden? ----------
neu_laden() {
  # $1 = Datei; fragt nur, wenn sie jünger als 14 Tage ist
  local f="$W/$1"
  if [ -f "$f" ] && [ -n "$(find "$f" -mtime -14 2>/dev/null)" ]; then
    local d
    d="$(date -r "$f" '+%d.%m.%Y')"
    read -r -p "$1 vom $d ist schon da. Wiederverwenden? [J/n] " a
    case "$a" in n|N|nein|Nein) return 0 ;; *) return 1 ;; esac
  fi
  return 0
}
LADE_ONLINE=1; LADE_MEISTER=1
neu_laden online.tsv.gz || LADE_ONLINE=0
neu_laden meister.tsv.gz || LADE_MEISTER=0

# ---------- 1. Online-Partien ----------
if [ $LADE_ONLINE = 1 ]; then
  schritt "1/3 Online-Partien von Lichess laden (ca. 20–30 Minuten)"
  "$PY" -u "$W/hole_daten.py" online 2>&1 | tee -a "$PROTOKOLL"
  [ "${PIPESTATUS[0]}" = 0 ] && [ -f "$W/online.tsv.gz" ] || fehler "Download der Online-Partien fehlgeschlagen."
else
  echo "1/3 Online-Partien: vorhandene Datei wird verwendet."
fi

# ---------- 2. Meisterpartien ----------
if [ $LADE_MEISTER = 1 ]; then
  schritt "2/3 Meisterpartien von The Week in Chess laden (ca. 30–60 Minuten)"
  "$PY" -u "$W/hole_daten.py" meister 2>&1 | tee -a "$PROTOKOLL"
  [ "${PIPESTATUS[0]}" = 0 ] && [ -f "$W/meister.tsv.gz" ] || fehler "Download der Meisterpartien fehlgeschlagen."
else
  echo "2/3 Meisterpartien: vorhandene Datei wird verwendet."
fi

# ---------- 3. Datenpaket bauen ----------
schritt "3/3 Datenpaket bauen (ca. 1–1,5 Stunden)"
"$PY" -u "$W/explorer_build.py" --meister "$W/meister.tsv.gz" --online "$W/online.tsv.gz" \
  --version "$VERSION" --meister-min 3 1 --online-min 6 2 --out "$AUSGABE" 2>&1 | tee -a "$PROTOKOLL"
[ "${PIPESTATUS[0]}" = 0 ] || fehler "Bau des Datenpakets fehlgeschlagen."
ZIP="$AUSGABE/schach-eroeffnungen-$VERSION.zip"
[ -f "$ZIP" ] || fehler "Datenpaket wurde nicht erzeugt."

echo
echo "============================================================"
echo " Fertig: $ZIP"
echo " SHA-256: $(cut -d' ' -f1 < "$ZIP.sha256" 2>/dev/null)"
echo
echo " So geht es weiter:"
echo "  1. Die ZIP-Datei per FTP nach  schach/_intern/updates/  laden"
echo "  2. https://sbck.de/schach  →  Verwaltung  →  Daten  →  Importieren"
echo "============================================================"
osascript -e 'display notification "Datenpaket ist fertig" with title "Schach" sound name "Glass"' 2>/dev/null
open -R "$ZIP" 2>/dev/null
fertig 0
