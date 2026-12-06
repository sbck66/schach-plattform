# Schachplattform

Webbasierte Schachplattform: Spielen gegen Stockfish im Browser, Partien analysieren,
Eröffnungen mit eigener Datenbank trainieren. Läuft auf einfachem PHP/MySQL-Webspace
(entwickelt für 1blu Homepage Power, Adresse https://sbck.de/schach).

## Aufbau

```
src/schach/            wird 1:1 als Ordner "schach" auf den Webspace geladen
├─ index.php           einziger Einstieg: Anmeldung, App (app.html), Verwaltung (?p=…)
├─ install/            Installer, sperrt sich nach der Einrichtung
├─ admin/              leitet nur noch alte Lesezeichen weiter (seit 2.0)
├─ api/                JSON-Schnittstellen
└─ _intern/            per .htaccess gesperrt
   ├─ app/             PHP-Klassen (Namespace Schach\)
   ├─ seiten/          Anmeldung und Verwaltung (von index.php eingebunden)
   ├─ sitzungen/       Sitzungsdateien (zur Laufzeit angelegt, nicht im Repo)
   ├─ migrations/      0001_name.sql (+ optional 0001_name.down.sql)
   ├─ VERSION          aktuelle Version
   ├─ updates/         hochgeladene Pakete (nicht im Repo)
   └─ backups/         automatische Sicherungen (nicht im Repo)
tools/build.py         baut Installations- und Update-ZIPs
tests/e2e.py           End-to-End-Test gegen Apache + PHP + MySQL
tests/regeln_test.php  Schachregeln des Servers (Perft, Matt, Remis), läuft ohne Datenbank
docs/ANLEITUNG.md      Installation und Updates für den Betreiber
```

## Release erstellen

1. Version in `src/schach/_intern/VERSION` erhöhen und Abschnitt `## <version>` in `CHANGELOG.md` schreiben.
2. Neue Migrationen als `_intern/migrations/NNNN_name.sql` anlegen. Tabellen, die sie verändern,
   in der ersten Zeile angeben: `-- backup_tables: tabelle1, tabelle2` (werden vorher gesichert).
   Für neue Tabellen eine `NNNN_name.down.sql` mit dem Rückweg anlegen.
3. Committen, dann `python3 tools/build.py update --since v<letzte-version>`.
4. Tag setzen: `git tag v<version>`.
5. `dist/schach-update-<version>.zip` und die SHA-256-Prüfsumme an den Betreiber geben.

## Datenpaket Eröffnungsdatenbank erstellen

Betreiber: auf dem Mac `tools/mac/Eröffnungen aktualisieren.command` (liegt dort in `Dokumente/schach`,
daneben `werkzeuge/` mit `hole_daten.py` und `explorer_build.py`) per Doppelklick; erledigt die Schritte unten
mit den Schwellen `--meister-min 3 1 --online-min 6 2`. Siehe docs/ANLEITUNG.md.

1. Partien holen (auf einem Rechner mit freiem Internet): `python3 tools/hole_daten.py online` und
   `… meister` (`tools/hole_daten.py`). Ergebnis: `online.tsv.gz`, `meister.tsv.gz`.
2. `python3 tools/explorer_build.py --meister meister.tsv.gz --online online.tsv.gz --version JJJJ.MM`
   (braucht python-chess) → `dist/schach-eroeffnungen-JJJJ.MM.zip` + `.sha256`.
3. Eröffnungsnamen aktualisieren: `a.tsv` … `e.tsv` aus github.com/lichess-org/chess-openings laden,
   `python3 tools/eco_build.py a.tsv b.tsv c.tsv d.tsv e.tsv` (deutsche Namen über `tools/eco_de.py`).

## Tests

```
php tests/regeln_test.php
python3 tests/e2e.py --base http://localhost/schach --webroot /var/www/html/schach \
    --db-name schach_test --db-user schach --db-pass geheim123
```
