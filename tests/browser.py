#!/usr/bin/env python3
"""
Browser-Test der Spiel-Oberfläche mit Playwright (Chrome).

  python3 tests/browser.py --base http://localhost/schach --out /tmp/shots

Prüft: Laden ohne Konsolenfehler, Partie starten, Züge per Klick, Antwortzeit der KI je Stufe,
Tipp, Zurücknehmen, Brett drehen, Schachmatt-Erkennung, Uhr, Handy-Ansicht.
"""
from __future__ import annotations

import argparse
import re
import sys
import time
from pathlib import Path

from playwright.sync_api import Page, sync_playwright

ok_count = 0

PGN_DE = """[Event "Vereinsmeisterschaft"]
[White "Müller"]
[Black "Schäfer"]
[Result "*"]

1. e4 e5 2. Sf3 (2. f4 exf4) 2... Sc6 3. Lb5 {Spanisch} a6 4. La4 Sf6 5. 0-0 *"""


def check(cond: bool, msg: str) -> None:
    global ok_count
    if not cond:
        print(f"FEHLER: {msg}")
        sys.exit(1)
    ok_count += 1
    print(f"  ok  {msg}")


def square_xy(page: Page, sq: str, orientation: str = "white") -> tuple[float, float]:
    box = None
    for _ in range(50):  # Brett kann gerade erst eingeblendet werden
        box = page.locator("cg-board:visible").first.bounding_box()
        if box:
            break
        page.wait_for_timeout(100)
    f = "abcdefgh".index(sq[0])
    r = int(sq[1]) - 1
    if orientation == "black":
        f, r = 7 - f, 7 - r
    size = box["width"] / 8
    return box["x"] + (f + 0.5) * size, box["y"] + (7 - r + 0.5) * size


def click_move(page: Page, frm: str, to: str, orientation: str = "white") -> None:
    page.mouse.click(*square_xy(page, frm, orientation))
    page.mouse.click(*square_xy(page, to, orientation))


def plies(page: Page) -> int:
    cells = page.locator(".notation:visible td:not(.nr)").all_inner_texts()
    return len([c for c in cells if c.strip()])


def wait_plies(page: Page, n: int, timeout: float = 15) -> float:
    t0 = time.time()
    while time.time() - t0 < timeout:
        if plies(page) >= n:
            return time.time() - t0
        page.wait_for_timeout(50)
    raise AssertionError(f"Nach {timeout}s nur {plies(page)} Halbzüge statt {n}")


def new_game(page: Page, level: int, color: str = "Weiß", time_control: str = "Ohne Zeitlimit") -> None:
    if not page.locator("#ng-title").is_visible():
        page.get_by_role("button", name="Neue Partie").click()
    page.locator(f".levels label:has(.nr:text-is('{level}'))").click()
    page.locator(f"label.opt:has(.name:text-is('{color}'))").click()
    page.locator(f"label.opt:has(.name:text-is('{time_control}'))").click()
    page.get_by_role("button", name="Partie starten").click()


def login(page: Page, base: str, remember: bool = False, shot: Path | None = None) -> None:
    page.goto(base + "/")
    page.wait_for_selector("input[name=password]")
    if shot:
        page.screenshot(path=shot)
    page.fill("input[name=password]", "Springer-e4-2026")
    if remember:
        page.check("input[name=remember]")
    page.get_by_role("button", name="Anmelden").click()


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("--base", required=True)
    ap.add_argument("--out", default="/tmp/shots")
    ap.add_argument("--chrome", default="/usr/bin/google-chrome")
    a = ap.parse_args()
    out = Path(a.out)
    out.mkdir(parents=True, exist_ok=True)

    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=a.chrome, args=["--autoplay-policy=no-user-gesture-required"])
        page = browser.new_page(viewport={"width": 1280, "height": 860})
        errors: list[str] = []
        page.on("console", lambda m: errors.append(m.text) if m.type == "error" else None)
        page.on("pageerror", lambda e: errors.append(str(e)))

        print("Anmelden")
        page.goto(a.base + "/")
        check(page.locator("#ng-title").count() == 0 and page.locator("input[name=password]").count() == 1,
              "ohne Anmeldung nur die Anmeldeseite")
        login(page, a.base, remember=True, shot=out / "00-anmelden.png")

        print("Laden")
        page.wait_for_selector("#ng-title")
        check(page.title().startswith("Schach"), "Seite lädt, Dialog „Neue Partie“ erscheint")
        page.screenshot(path=out / "01-neue-partie.png")

        print("Partie Stufe 1, Weiß")
        new_game(page, 1)
        page.wait_for_selector("cg-board piece")
        check(page.locator("cg-board:visible piece").count() == 32, "32 Figuren auf dem Brett")
        page.mouse.click(*square_xy(page, "e2"))
        page.wait_for_timeout(100)
        check(page.locator("cg-board:visible square.move-dest").count() == 2, "Zielfelder für e2 werden angezeigt")
        page.mouse.click(*square_xy(page, "e4"))
        dt = wait_plies(page, 2)
        check(dt < 2.0, f"KI antwortet auf Stufe 1 in {dt:.2f} s")
        check(page.locator("cg-board:visible square.last-move").count() == 2, "letzter Zug hervorgehoben")
        click_move(page, "e2", "e5")  # illegal (Feld besetzt/zu weit) -> nichts passiert
        page.wait_for_timeout(300)
        check(plies(page) == 2, "illegaler Zug wird ignoriert")

        print("Tipp, Zurücknehmen, Drehen")
        page.get_by_role("button", name="Tipp").click()
        page.wait_for_selector(".tipp", timeout=8000)
        check(page.locator("cg-container svg g").count() + page.locator("cg-shapes svg g, svg.cg-shapes g").count() >= 1, "Tipp zeigt Pfeil")
        tip = page.locator(".tipp strong").inner_text()
        check(len(tip) >= 2, f"Tipp-Text: {tip}")
        page.screenshot(path=out / "02-tipp.png")
        page.get_by_role("button", name="Zurücknehmen").click()
        page.wait_for_timeout(300)
        check(plies(page) == 0, "Zurücknehmen nimmt eigenen und KI-Zug zurück")
        page.get_by_role("button", name="Brett drehen").click()
        page.wait_for_timeout(300)
        check(page.locator(".cg-wrap.orientation-black:visible").count() == 1, "Brett gedreht")
        page.get_by_role("button", name="Brett drehen").click()

        print("Antwortzeiten je Stufe (Ziel Stufen 1–4: unter 1,5 s)")
        for lvl in range(1, 7):
            new_game(page, lvl)
            page.wait_for_timeout(300)
            times = []
            for frm, to in (("d2", "d4"), ("g1", "f3")):
                n = plies(page)
                click_move(page, frm, to)
                times.append(wait_plies(page, n + 2))
                page.wait_for_timeout(100)
                if plies(page) < n + 2:
                    break
            worst = max(times)
            print(f"      Stufe {lvl}: {', '.join(f'{t:.2f}' for t in times)} s")
            if lvl <= 4:
                check(worst < 1.6, f"Stufe {lvl} antwortet in höchstens {worst:.2f} s")

        print("Spiel als Schwarz")
        new_game(page, 2, "Schwarz")
        wait_plies(page, 1)
        check(page.locator(".cg-wrap.orientation-black:visible").count() == 1, "Brett aus Sicht von Schwarz, KI zieht zuerst")

        print("Uhr")
        new_game(page, 1, "Weiß", "3 + 2")
        check(page.locator(".uhr").count() == 2, "zwei Uhren sichtbar")
        click_move(page, "e2", "e4")
        wait_plies(page, 2)
        page.wait_for_timeout(1200)
        mine = page.locator(".uhr.ich strong").inner_text()
        check(mine in ("3:02", "3:01", "3:00", "2:59"), f"eigene Uhr läuft mit Inkrement ({mine})")
        name = page.locator(".info .eroeffnung .eco").inner_text() + " " + page.locator(".info .eroeffnung .name").inner_text()
        check(len(name) > 4 and name[0] in "ABCDE", f"Eröffnung wird beim Spielen angezeigt: {name!r}")
        page.screenshot(path=out / "03-blitz.png")
        page.get_by_role("button", name="Neue Partie").click()
        check(page.locator(".kategorie .kat-name", has_text="Klassisch").count() == 1, "Kategorie Klassisch angeboten")
        page.screenshot(path=out / "03b-bedenkzeiten.png")
        new_game(page, 1, "Weiß", "90 + 30")
        page.wait_for_timeout(300)
        check(page.locator(".uhr.ich strong").inner_text() == "1:30:00", "Klassisch 90 + 30: Uhr zeigt 1:30:00")

        print("Schachmatt erkennen (Schäfermatt gegen Stufe 1 ist zufällig – daher Aufgabe testen)")
        page.once("dialog", lambda d: d.accept())
        page.get_by_role("button", name="Aufgeben").click()
        page.wait_for_timeout(200)
        status = page.locator(".status").inner_text()
        check("Schwarz gewinnt" in status and "Aufgabe" in status, f"Aufgabe wird angezeigt: {status}")

        print("Einstellungen")
        page.get_by_role("button", name="Einstellungen").click()
        page.get_by_role("radio", name="Blau").click()
        page.get_by_role("radio", name="Merida").click()
        page.get_by_role("button", name="Fertig").click()
        page.reload()
        page.wait_for_selector("#ng-title")
        page.get_by_role("button", name="Partie starten").click()
        bg = page.evaluate("getComputedStyle(document.querySelector('.seite')).getPropertyValue('--feld-dunkel')")
        check(bg.strip() == "#8ca2ad", "Brettfarbe bleibt nach Neuladen erhalten")
        page.wait_for_timeout(300)
        img = page.evaluate("getComputedStyle(document.querySelector('cg-board piece.knight.white')).backgroundImage")
        check("figuren/merida/wN.svg" in img, "Figurensatz Merida aktiv")
        page.screenshot(path=out / "09-merida.png")
        page.get_by_role("button", name="Einstellungen").click()
        page.get_by_role("radio", name="Klassisch").click()
        page.get_by_role("button", name="Fertig").click()
        page.wait_for_timeout(200)
        img = page.evaluate("getComputedStyle(document.querySelector('cg-board piece.knight.white')).backgroundImage")
        check("figuren/" not in img, "zurück zu den klassischen Figuren")

        print("Analyse")
        page.goto(a.base + "/#/analyse")
        page.reload()
        page.wait_for_selector("main.analyse")
        page.get_by_role("button", name="Partie laden (PGN / FEN)").click()
        page.get_by_role("textbox", name="PGN einfügen").fill(PGN_DE)
        page.get_by_role("button", name="PGN laden").click()
        page.wait_for_timeout(300)
        moves = page.locator(".baum .zug").all_inner_texts()
        check(moves[:4] == ["e4", "e5", "Sf3", "f4"], f"deutsche PGN mit Variante gelesen: {moves[:6]}")
        check(page.locator(".baum .kommentar").count() == 1, "Kommentar angezeigt")
        check("Müller – Schäfer" in page.locator(".kopfdaten").inner_text(), "Kopfdaten angezeigt")
        page.locator(".baum .zug", has_text="Lb5").click()
        page.keyboard.press("ArrowRight")
        check(page.locator(".zug.aktuell").inner_text() == "a6", "Pfeil rechts geht einen Halbzug vor")
        page.keyboard.press("ArrowLeft")
        page.keyboard.press("ArrowLeft")
        check(page.locator(".zug.aktuell").inner_text() == "Sc6", "Pfeil links geht zurück")
        page.keyboard.press("ArrowUp")
        check(page.locator(".zug.aktuell").count() == 0, "Pfeil hoch springt an den Anfang")
        page.keyboard.press("ArrowDown")
        check(page.locator(".zug.aktuell").inner_text() == "O-O", "Pfeil runter springt ans Ende")
        t0 = time.time()
        while time.time() - t0 < 10:
            d = page.locator(".eval .leise").inner_text()
            if int(d.split()[1].split("/")[0]) >= 12:
                break
            page.wait_for_timeout(200)
        ev = page.locator(".eval .wert").inner_text()
        check(ev[0] in "+−0#", f"Bewertung angezeigt: {ev}, {d}")
        check(page.locator(".pv .pvzug").count() >= 3, "Hauptvariante angezeigt")
        # beide Werte im selben Moment lesen (die Engine rechnet weiter)
        ev, bar = page.evaluate("[document.querySelector('.eval .wert').innerText, document.querySelector('[role=meter]').getAttribute('aria-valuetext')]")
        check(bar == ev, "Bewertungsleiste zeigt denselben Wert")
        page.screenshot(path=out / "07-analyse.png")

        page.keyboard.press("End")
        page.wait_for_timeout(200)
        check(page.locator(".analyse .geschlagen").count() == 1, "Kachel mit geschlagenen Figuren in der Analyse")

        print("Varianten bearbeiten")
        page.keyboard.press("ArrowUp")
        click_move(page, "d2", "d4")
        page.wait_for_timeout(200)
        check(page.locator(".zug.aktuell").inner_text() == "d4" and "var" in (page.locator(".zug.aktuell").get_attribute("class") or ""), "neuer Zug wird als Variante angelegt")
        page.get_by_role("button", name="Variante nach oben").click()
        check(page.locator(".baum .zug").first.inner_text() == "d4", "Variante zur Hauptvariante gemacht")
        page.get_by_role("button", name="Zug und Folgezüge löschen").click()
        check(page.locator(".baum .zug").first.inner_text() == "e4", "Variante gelöscht")
        page.locator(".pv .pvzug").first.click() if page.locator(".pv .pvzug").count() else None

        print("PGN-Datei (Windows-Zeichensatz)")
        f = out / "test-latin1.pgn"
        f.write_bytes('[White "Jürgen"]\n[Black "Björn"]\n\n1. d4 d5 2. c4 *\n'.encode("cp1252"))
        page.get_by_role("button", name="Partie laden (PGN / FEN)").click()
        page.locator(".datei input").set_input_files(str(f))
        page.wait_for_timeout(300)
        check("Jürgen – Björn" in page.locator(".kopfdaten").inner_text(), "Umlaute aus Windows-Datei korrekt")

        print("FEN laden und Fehler")
        page.get_by_role("button", name="Partie laden (PGN / FEN)").click()
        page.locator(".dialog input:not([type=file])").fill("quatsch")
        page.get_by_role("button", name="Stellung laden").click()
        check(page.locator(".dialog .warnung").count() == 1, "ungültige FEN wird gemeldet")
        page.locator(".dialog input:not([type=file])").fill("6k1/5ppp/8/8/8/8/8/R5K1 w - - 0 1")
        page.get_by_role("button", name="Stellung laden").click()
        click_move(page, "a1", "a8")
        page.wait_for_timeout(300)
        check("Schachmatt" in page.locator(".engine").inner_text(), "Matt in der Analyse erkannt")
        check(page.locator(".baum .zug").first.inner_text() == "Ta8#", "Mattzug in Notation")

        print("Gespielte Partie analysieren")
        page.goto(a.base + "/#/")
        page.wait_for_timeout(300)
        new_game(page, 1)
        click_move(page, "e2", "e4")
        wait_plies(page, 2)
        page.get_by_role("button", name="Partie analysieren").click()
        page.wait_for_selector("main.analyse:visible")
        page.wait_for_timeout(300)
        check(page.locator(".analyse .baum .zug").count() == 2, "Partie in Analyse übernommen")
        check(page.locator(".zug.aktuell").count() == 1, "Analyse steht am Ende der Partie")
        page.goto(a.base + "/#/")
        page.wait_for_timeout(300)
        check(plies(page) == 2, "Partie läuft nach dem Wechsel weiter")

        print("Eröffnungen (Testdaten aus tests/e2e.py)")
        page.goto(a.base + "/#/eroeffnungen")
        page.wait_for_selector("main.eroeffnungen:visible")
        page.get_by_role("radio", name="Meisterpartien").click()
        page.wait_for_selector(".statistik tbody tr")
        rows = page.locator(".statistik tbody tr").all_inner_texts()
        check(len(rows) == 2 and rows[0].startswith("e4"), f"Zugstatistik der Grundstellung: {[r.split()[0] for r in rows]}")
        t0 = time.time()
        page.locator(".statistik tbody tr", has_text="e4").first.click()
        page.wait_for_function("document.querySelector('.statistik tbody tr') && document.querySelector('.statistik tbody tr').innerText.startsWith('e5')")
        check(True, f"Klick auf Zug spielt ihn, neue Statistik nach {1000 * (time.time() - t0):.0f} ms")
        page.locator(".statistik tbody tr", has_text="e5").first.click()
        page.wait_for_timeout(150)
        click_move(page, "g1", "f3")
        page.wait_for_timeout(150)
        click_move(page, "b8", "c6")
        page.wait_for_timeout(150)
        click_move(page, "f1", "b5")
        page.wait_for_timeout(300)
        name = page.locator(".eroeffnungen .name").inner_text()
        check("C60" in name and "Spanische Partie" in name, f"Eröffnungsname: {name!r}")
        check(page.locator(".statistik").inner_text().find("a6") >= 0, "Statistik zeigt a6 in deutscher Notation")
        page.screenshot(path=out / "08-eroeffnungen.png")
        page.get_by_role("radio", name="Online-Partien").click()
        page.wait_for_timeout(400)
        check("keine Partien" in page.locator(".statistik").inner_text(), "Online-Filter: keine Partien in dieser Stellung")
        page.fill(".suche input", "berliner")
        page.locator(".treffer button", has_text="C65").first.click()
        page.wait_for_timeout(300)
        check("Berliner Verteidigung" in page.locator(".eroeffnungen .name").inner_text(), "Suche lädt die Berliner Verteidigung")
        page.get_by_role("button", name="In der Analyse öffnen").click()
        page.wait_for_selector("main.analyse:visible")
        page.wait_for_timeout(300)
        check("C65" in page.locator(".analyse .eroeffnung").inner_text(), "Analyse zeigt den Eröffnungsnamen")

        print("Hell/Dunkel")
        bg = lambda: page.evaluate("getComputedStyle(document.body).backgroundColor")
        light_bg = bg()
        page.locator("header button.modus").click()
        page.wait_for_timeout(200)
        check(page.evaluate("document.documentElement.dataset.theme") == "dunkel" and bg() != light_bg, "Schalter wechselt in den dunklen Modus")
        page.screenshot(path=out / "14-dunkel.png")
        page.reload()
        page.wait_for_selector("header button.modus")
        check(page.evaluate("document.documentElement.dataset.theme") == "dunkel", "dunkler Modus bleibt nach Neuladen")
        page.goto(a.base + "/?p=home")
        check(page.evaluate("document.documentElement.dataset.theme") == "dunkel", "Verwaltung folgt dem Modus")
        page.screenshot(path=out / "15-verwaltung-dunkel.png")
        page.goto(a.base + "/#/analyse")
        page.wait_for_selector("main.analyse:visible")
        page.locator("header button.zahnrad[aria-label=Einstellungen]").click()
        page.get_by_role("radio", name="Automatisch").click()
        check(page.evaluate("document.documentElement.dataset.theme") is None and bg() == light_bg, "Automatisch folgt dem System (hier hell)")
        page.keyboard.press("Escape")

        print("Verwaltung im Menü")
        page.locator("header nav a", has_text="Verwaltung").click()
        page.wait_for_selector("text=Installierte Version")
        check(page.locator("nav.unter a.aktiv").inner_text() == "Übersicht", "Verwaltung öffnet sich mit Übersicht")
        page.screenshot(path=out / "09-verwaltung.png")
        page.locator("header nav a", has_text="Analyse").click()
        page.wait_for_selector("main.analyse:visible")
        check(page.locator("header nav a.aktiv").inner_text() == "Analyse", "zurück zur Analyse über das Menü")

        print("Meine Partien")
        page.goto(a.base + "/#/partien")
        page.wait_for_selector("main.partien:visible tbody tr")
        check(page.locator("main.partien tbody tr", has_text="Gegen Computer").count() >= 1, "Computerpartien automatisch gespeichert")
        page.goto(a.base + "/#/")
        page.wait_for_timeout(300)
        if page.locator("#ng-title").count() == 0:
            page.get_by_role("button", name="Neue Partie").click()
        new_game(page, 1)
        click_move(page, "d2", "d4")
        wait_plies(page, 2)
        page.wait_for_selector("text=In „Meine Partien“ gespeichert")
        check(True, "laufende Partie gespeichert")
        page.reload()
        page.wait_for_selector("#ng-title")
        page.wait_for_selector(".fortsetzen")
        page.screenshot(path=out / "10-fortsetzen.png")
        page.locator(".fortsetzen button", has_text="Fortsetzen").click()
        page.wait_for_timeout(500)
        check(plies(page) == 2 and page.locator(".notation:visible td").nth(1).inner_text() == "d4", "Partie nach Neuladen fortgesetzt (angemeldet geblieben)")

        print("Eröffnungsbuch in der Analyse")
        page.goto(a.base + "/#/analyse")
        page.wait_for_selector("main.analyse:visible")
        page.get_by_role("button", name="Neues Brett").click()
        page.evaluate("window.scrollTo(0, 0)")
        check(page.locator("main.analyse .buch").count() == 0, "Buch zunächst ausgeblendet")
        page.locator("main.analyse button.eroeffnung").click()
        page.locator("main.analyse .buch").get_by_role("radio", name="Meister").click()
        page.wait_for_timeout(120)
        page.wait_for_function("[...document.querySelectorAll('.buch .statistik')].every(e => e.getAttribute('aria-busy') !== 'true')")
        page.wait_for_selector("main.analyse .buch tbody tr")
        rows = page.locator("main.analyse .buch tbody tr").all_inner_texts()
        check(len(rows) == 2 and rows[0].startswith("e4"), f"Klick auf Eröffnung blendet das Buch ein: {[r.split()[0] for r in rows]}")
        page.locator("main.analyse .buch tbody tr", has_text="e4").first.click()
        page.wait_for_function("document.querySelector('main.analyse .buch tbody tr')?.innerText.startsWith('e5')")
        check(page.locator("main.analyse .baum .zug").count() == 1 and page.locator("main.analyse button.eroeffnung .eco").count() == 1,
              "Zug aus dem Buch gespielt, Eröffnungsname erscheint")
        page.locator("main.analyse .buch tbody tr").first.hover()
        page.wait_for_timeout(200)
        check(page.locator("main.analyse cg-container svg.cg-shapes g").count() >= 1, "Pfeil für den Buchzug unter der Maus")
        page.screenshot(path=out / "18-eroeffnungsbuch.png")
        page.locator("main.analyse button.eroeffnung").click()
        page.wait_for_timeout(150)
        check(page.locator("main.analyse .buch").count() == 0, "zweiter Klick blendet das Buch wieder aus")

        print("Eröffnungsbuch beim Spielen")
        page.goto(a.base + "/#/")
        page.wait_for_timeout(300)
        new_game(page, 1)
        page.wait_for_timeout(300)
        page.locator("button.buchknopf:visible").click()
        page.locator(".panel:visible .buch").get_by_role("radio", name="Meister").click()
        page.wait_for_timeout(120)
        page.wait_for_function("[...document.querySelectorAll('.buch .statistik')].every(e => e.getAttribute('aria-busy') !== 'true')")
        page.wait_for_selector(".panel:visible .buch tbody tr")
        check(page.locator(".panel:visible .buch tbody tr").first.inner_text().startswith("e4"), "Buch auf der Spielseite eingeblendet")
        page.evaluate("""() => { window.__cls = 0; window.__bw = new Set();
          new PerformanceObserver(l => { for (const e of l.getEntries()) window.__cls += e.value }).observe({type: 'layout-shift'});
          const b = document.querySelector('.ansicht:not([hidden]) cg-board') || document.querySelector('main:not([hidden]) cg-board');
          new ResizeObserver(es => { for (const e of es) window.__bw.add(Math.round(e.contentRect.width)) }).observe(b); }""")
        page.locator(".panel:visible .buch tbody tr", has_text="e4").first.click()
        wait_plies(page, 2)
        check(True, "Zug aus dem Buch gespielt, Computer antwortet")
        click_move(page, "g1", "f3")
        wait_plies(page, 4)
        page.wait_for_timeout(400)
        cls, bw = page.evaluate("[window.__cls, [...window.__bw]]")
        check(cls < 0.005 and len(bw) <= 1, f"beim Ziehen springt nichts (Layout-Verschiebung {cls:.4f}, Brettbreiten {bw})")
        page.wait_for_function("(document.querySelector('.ansicht:not([hidden]) .brett [role=meter]')?.getAttribute('aria-valuetext') || '…') !== '…'", timeout=20000)
        bt = page.locator(".ansicht:not([hidden]) .brett [role=meter]").get_attribute("aria-valuetext")
        check(bool(re.match(r"^([+−]?\d+,\d\d|#)", bt)), f"Bewertungsbalken beim Spielen zeigt {bt}")
        page.screenshot(path=out / "19-buch-spielen.png")
        page.locator("button.buchknopf:visible").click()
        page.wait_for_timeout(150)
        check(page.locator(".panel:visible .buch").count() == 0, "Buch auf der Spielseite wieder ausgeblendet")

        print("Brettgröße mit dem Ziehgriff")
        # Breite der Brettspalte (Brett + ggf. Bewertungsbalken)
        bw = lambda: page.evaluate("Math.round(document.querySelector('.ansicht:not([hidden]) section.brett').getBoundingClientRect().width)")
        vorher = bw()
        g = page.locator(".groesse:visible").bounding_box()
        gx, gy = g["x"] + g["width"] / 2, g["y"] + g["height"] / 2
        page.mouse.move(gx, gy); page.mouse.down(); page.mouse.move(gx - 120, gy - 120, steps=6); page.mouse.up()
        page.wait_for_timeout(200)
        kleiner = bw()
        check(kleiner < vorher - 80, f"Ziehen verkleinert das Brett ({vorher} → {kleiner} px)")
        page.reload(); page.wait_for_selector(".ansicht:not([hidden]) cg-board"); page.wait_for_timeout(400)
        check(abs(bw() - kleiner) <= 2, "Brettgröße bleibt nach dem Neuladen erhalten")
        page.goto(a.base + "/#/analyse"); page.wait_for_selector("main.analyse:visible")
        page.locator(".groesse:visible").dblclick(); page.wait_for_timeout(200)
        check(page.locator(".groesse:visible").get_attribute("aria-valuetext") == "automatisch"
              and page.evaluate("JSON.parse(localStorage.getItem('schach.einstellungen.v1')).boardSize") == 0,
              "Doppelklick stellt die automatische Größe wieder her (auch in der Analyse)")

        print("Aus der Analyse gegen den Computer weiterspielen")
        page.goto(a.base + "/#/analyse")
        page.wait_for_selector("main.analyse:visible")
        page.get_by_role("button", name="Partie laden (PGN / FEN)").click()
        page.get_by_role("textbox", name="PGN einfügen").fill("1. e4 e5 2. Sf3 Sc6 3. Lb5 a6")
        page.get_by_role("button", name="PGN laden").click()
        page.wait_for_timeout(300)
        page.locator(".analyse .baum .zug", has_text="Sf3").click()
        page.get_by_role("button", name="Gegen Computer weiterspielen").click()
        page.wait_for_selector("#ng-title")
        check("weiterspielen" in page.locator("#ng-title").inner_text() and "Schwarz ist am Zug" in page.locator(".ab-stellung").inner_text(),
              "Dialog zeigt die Ausgangsstellung")
        check(page.locator("label.opt.aktiv", has_text="Schwarz").count() == 1, "Farbe der Seite am Zug vorgewählt")
        page.locator(".levels label:has(.nr:text-is('1'))").click()
        page.locator("label.opt:has(.name:text-is('Ohne Zeitlimit'))").click()
        page.get_by_role("button", name="Partie starten").click()
        page.wait_for_timeout(400)
        check(plies(page) == 3 and page.locator(".cg-wrap:visible.orientation-black").count() == 1,
              "Partie beginnt nach 2. Sf3, Brett aus Sicht von Schwarz")
        check(page.get_by_role("button", name="Zurücknehmen").is_disabled(), "Züge aus der Analyse lassen sich nicht zurücknehmen")
        click_move(page, "b8", "c6", "black")
        wait_plies(page, 5)
        check(True, "Computer antwortet ab der Stellung")
        page.get_by_role("button", name="Zurücknehmen").click()
        page.wait_for_timeout(300)
        check(plies(page) == 3, "Zurücknehmen nur bis zur Ausgangsstellung")
        page.locator(".speicherstand:visible", has_text="gespeichert").wait_for(timeout=5000)
        page.screenshot(path=out / "17-ab-stellung.png")

        print("Stellung aufbauen")
        page.goto(a.base + "/#/analyse")
        page.wait_for_selector("main.analyse:visible")
        page.get_by_role("button", name="Neues Brett").click()
        page.get_by_role("button", name="Stellung aufbauen").click()
        page.wait_for_selector(".editor cg-board piece")

        def ed_xy(sq: str) -> tuple[float, float]:
            box = page.locator(".editor cg-board").bounding_box()
            f, r = "abcdefgh".index(sq[0]), int(sq[1]) - 1
            size = box["width"] / 8
            return box["x"] + (f + 0.5) * size, box["y"] + (7 - r + 0.5) * size

        check(page.locator(".editor cg-board piece").count() == 32, "Editor startet mit der aktuellen Stellung")
        page.get_by_role("button", name="Leeres Brett").click()
        page.wait_for_timeout(200)
        check("leer" in page.locator(".editor .fehler").inner_text() and page.get_by_role("button", name="Analysieren").is_disabled(),
              "leeres Brett wird abgelehnt")
        page.get_by_role("button", name="König Weiß").click()
        page.mouse.click(*ed_xy("e1"))
        page.wait_for_timeout(150)
        check("genau einen König" in page.locator(".editor .fehler").inner_text(), "fehlender König wird gemeldet")
        page.get_by_role("button", name="König Schwarz").click()
        page.mouse.click(*ed_xy("e8"))
        page.get_by_role("button", name="Turm Weiß").click()
        page.mouse.click(*ed_xy("h1"))
        page.get_by_role("button", name="Dame Weiß").click()
        page.mouse.click(*ed_xy("a1"))
        page.mouse.click(*ed_xy("b1"))
        page.mouse.click(*ed_xy("b1"))  # zweites Tippen entfernt die Figur wieder
        page.wait_for_timeout(150)
        check(page.locator(".editor cg-board piece").count() == 4, "Figuren per Antippen gesetzt und entfernt")
        page.get_by_role("button", name="Verschieben").click()
        page.mouse.move(*ed_xy("a1"))
        page.mouse.down()
        page.mouse.move(*ed_xy("c5"), steps=5)
        page.mouse.up()
        page.wait_for_timeout(150)
        page.locator(".editor label", has_text="Weiß 0-0").first.locator("input").check()
        fen = page.get_by_label("FEN der Stellung").input_value()
        check(fen == "4k3/8/8/2Q5/8/8/8/4K2R w K - 0 1", f"Figur verschoben, Rochaderecht gesetzt: {fen}")
        check(page.locator(".editor label", has_text="Weiß 0-0-0").locator("input").is_disabled(), "unmögliche Rochade gesperrt")
        page.screenshot(path=out / "16-stellung-aufbauen.png")
        page.get_by_label("FEN einfügen").fill("4k3/4Q3/8/8/8/8/8/4K3 w - - 0 1")
        page.get_by_role("button", name="Laden", exact=True).click()
        page.wait_for_timeout(150)
        check("im Schach" in page.locator(".editor .fehler").inner_text(), "Schwarz im Schach, aber Weiß am Zug: abgelehnt")
        page.get_by_label("FEN einfügen").fill("4k3/8/8/8/8/8/8/R3K2R w KQ - 0 1")
        page.get_by_role("button", name="Laden", exact=True).click()
        page.wait_for_timeout(150)
        check(page.locator(".editor .fehler").count() == 0 and page.locator(".editor cg-board piece").count() == 4, "FEN eingefügt")
        page.get_by_role("button", name="Analysieren").click()
        page.wait_for_timeout(400)
        check(page.locator(".editor").count() == 0 and page.locator("main.analyse cg-board:visible piece").count() == 4,
              "Stellung ins Analysebrett übernommen")
        click_move(page, "e1", "g1")
        page.wait_for_timeout(300)
        check("O-O" in page.locator(".analyse .baum").inner_text() or "0-0" in page.locator(".analyse .baum").inner_text(),
              "von der Stellung aus weiter analysiert (Rochade)")

        print("Aufgaben lösen (Notation ausgeblendet)")
        page.goto(a.base + "/#/analyse")
        page.wait_for_selector("main.analyse:visible")
        page.get_by_role("button", name="Partie laden (PGN / FEN)").click()
        page.get_by_role("textbox", name="PGN einfügen").fill(
            '[Event "Aufgabe"]\n\n1. e4 e5 2. Dh5 Sc6 3. Lc4 Sf6 {Lösung folgt} 4. Dxf7# 1-0')
        page.get_by_role("button", name="PGN laden").click()
        page.wait_for_timeout(300)
        page.locator("label.verbergen input").check()
        page.wait_for_timeout(300)
        check(page.locator(".analyse .baum").count() == 0 and page.locator(".analyse .engine").count() == 0
              and page.locator(".analyse .bemerkung").count() == 0, "Notation, Engine und Kommentare ausgeblendet")
        check(page.locator("cg-board:visible piece").count() == 32, "Aufgabe beginnt in der Ausgangsstellung")
        click_move(page, "d2", "d4")
        page.wait_for_timeout(150)
        check("nicht die Lösung" in page.locator(".rueckmeldung").inner_text(), "falscher Zug wird gemeldet")
        page.wait_for_timeout(900)
        check(page.locator("cg-board:visible square.last-move").count() == 0, "falscher Zug zurückgenommen")
        click_move(page, "e2", "e4")
        page.wait_for_timeout(900)
        check(page.locator("cg-board:visible square.last-move").count() == 2 and "Richtig" in page.locator(".rueckmeldung").inner_text(),
              "richtiger Zug, Gegenzug kommt automatisch")
        click_move(page, "d1", "h5")
        page.wait_for_timeout(900)
        click_move(page, "f1", "c4")
        page.wait_for_timeout(900)
        click_move(page, "h5", "f7")
        page.wait_for_timeout(300)
        check("gelöst" in page.locator(".rueckmeldung").inner_text(), "Aufgabe gelöst")
        page.screenshot(path=out / "15-aufgabe.png")
        check(page.evaluate("JSON.parse(localStorage.getItem('schach.einstellungen.v1')).hideNotation") is True,
              "Einstellung bleibt erhalten")
        page.locator("label.verbergen input").uncheck()
        page.wait_for_timeout(300)
        check(page.locator(".analyse .baum .zug").count() == 7 and page.locator(".analyse .engine").count() == 1,
              "Notation wieder eingeblendet, Lösung unverändert")

        print("Analysebrett speichern")
        doc_title = f"Testanalyse {int(time.time())}"
        page.goto(a.base + "/#/analyse")
        page.wait_for_selector("main.analyse:visible")
        page.get_by_role("button", name="Neues Brett").click()
        page.evaluate("window.scrollTo(0, 0)")  # Knopf liegt weiter unten; Brett wieder ins Bild
        page.wait_for_timeout(200)
        click_move(page, "e2", "e4")
        page.wait_for_timeout(150)
        click_move(page, "e7", "e5")
        page.wait_for_timeout(150)
        page.screenshot(path=out / "12-analyse-dok.png")
        check(page.locator(".dok-titel").inner_text().replace(" ", "").strip() == "NeuesAnalysebrett•", "ungespeichert markiert")
        page.locator(".dok-knoepfe button", has_text="Speichern").first.click()
        page.fill("#save-title ~ label input, .dialog input", doc_title)
        page.locator(".dialog button[type=submit]").click()
        page.wait_for_selector("text=Gespeichert in „Meine Partien“")
        check(page.locator(".dok-titel").inner_text().strip() == doc_title, "gespeichert, Markierung weg")
        click_move(page, "g1", "f3")
        page.wait_for_timeout(200)
        check(page.locator(".dok-titel").inner_text().strip().endswith("•"), "neuer Zug: wieder ungespeichert")
        page.keyboard.press("Control+s")
        page.wait_for_timeout(800)
        check(page.locator(".dok-titel").inner_text().strip() == doc_title, "Strg+S überschreibt ohne Nachfrage")
        page.locator(".analyse .baum .zug", has_text="e5").first.click()
        page.locator(".zeichen button", has_text="!?").click()
        page.locator(".bemerkung textarea").fill("Mein Kommentar {mit Klammern}")
        page.wait_for_timeout(200)
        check(page.locator(".analyse .baum .zug", has_text="e5!?").count() == 1
              and "Mein Kommentar (mit Klammern)" in page.locator(".analyse .baum .kommentar").inner_text(),
              "Bemerkung und Zeichen erscheinen in der Notation")
        page.locator(".zeichen button", has_text="!?").click()
        page.locator(".zeichen button", has_text="!!").click()
        check(page.locator(".analyse .baum .zug", has_text="e5!!").count() == 1
              and page.locator(".zeichen button[aria-pressed=true]").inner_text() == "!!", "Zeichen umgeschaltet")
        page.locator(".analyse .baum .zug", has_text="e4").first.click()
        check(page.locator(".bemerkung textarea").input_value() == "" and page.locator(".zeichen button[aria-pressed=true]").count() == 0,
              "anderer Zug: eigenes, leeres Feld")
        page.locator(".analyse .baum .zug", has_text="e5").first.click()
        check(page.locator(".bemerkung textarea").input_value() == "Mein Kommentar (mit Klammern)", "Bemerkung wieder im Feld")
        page.screenshot(path=out / "14-bemerkung.png")
        page.keyboard.press("Control+s")
        page.wait_for_timeout(800)
        check(page.locator(".dok-titel").inner_text().strip() == doc_title, "Bemerkung gespeichert")
        page.get_by_role("button", name="Neues Brett").click()
        page.goto(a.base + "/#/partien")
        page.fill("main.partien input[type=search]", doc_title)
        page.wait_for_function("document.querySelectorAll('main.partien tbody tr').length === 1")
        page.screenshot(path=out / "11-meine-partien.png")
        page.locator("main.partien button.titel").first.click()
        page.wait_for_selector("main.analyse:visible")
        page.wait_for_timeout(300)
        check(page.locator(".dok-titel").inner_text().strip() == doc_title and page.locator(".analyse .baum .zug").count() == 3
              and "Mein Kommentar" in page.locator(".analyse .baum").inner_text() and "e5!!" in page.locator(".analyse .baum").inner_text(),
              "gespeichertes Analysebrett mit Bemerkung geöffnet")

        print("PGN-Import in Meine Partien")
        pgn_file = out / "import.pgn"
        pgn_file.write_text('[White "Anna"]\n[Black "Bernd"]\n[Result "1-0"]\n\n1. e4 e5 2. Sf3 Sc6 1-0\n\n'
                            '[White "Carla"]\n[Black "Dirk"]\n[Result "0-1"]\n\n1. d4 d5 (1... Sf6) 0-1\n', encoding="utf-8")
        page.goto(a.base + "/#/partien")
        page.fill("main.partien input[type=search]", "")
        page.locator("main.partien input[type=file]").set_input_files(str(pgn_file))
        page.wait_for_selector("text=mit 2 Partien als Sammlung gespeichert")
        page.fill("main.partien input[type=search]", "import")
        page.wait_for_timeout(800)
        rows = page.locator("main.partien tbody tr", has_text="Sammlung · 2 Partien")
        check(rows.count() >= 1, "PGN-Datei mit 2 Partien wird eine Sammlung (ein Eintrag)")
        rows.first.locator("button.titel").click()
        page.wait_for_selector("main.analyse:visible .partiewahl")
        page.wait_for_timeout(300)
        check("Partie 1 von 2" in page.locator(".partiewahl").inner_text() and "Sammlung" in page.locator(".dok-titel").inner_text(),
              "Sammlung öffnet sich mit Partieauswahl")
        page.locator(".partiewahl select").select_option("1")
        page.wait_for_timeout(300)
        check("Carla" in page.locator(".kopfdaten").inner_text() and page.locator(".analyse .baum .zug").count() == 3,
              "zweite Partie der Sammlung mit Variante gewählt")
        page.screenshot(path=out / "13-sammlung.png")
        page.goto(a.base + "/#/partien")
        page.fill("main.partien input[type=search]", "import")
        page.wait_for_timeout(800)
        n = page.locator("main.partien tbody tr").count()
        page.once("dialog", lambda d: d.accept())
        page.locator("main.partien tbody tr").first.locator("button[aria-label=Löschen]").click()
        page.wait_for_function(f"document.querySelectorAll('main.partien tbody tr').length === {n - 1}")
        check(True, "Sammlung gelöscht")

        print("Mensch gegen Mensch am Gerät")
        page.goto(a.base + "/#/mensch")
        page.wait_for_selector("text=Am selben Gerät")
        page.locator(".mensch label", has_text="Weiß").locator("input").first.fill("Anna")
        page.locator(".mensch label", has_text="Schwarz").locator("input").first.fill("Bernd")
        page.locator(".mensch label", has_text="Brett nach jedem Zug drehen").locator("input").check()
        page.screenshot(path=out / "20-mensch-start.png")
        page.locator(".mensch button", has_text="Partie starten").click()
        page.wait_for_selector("cg-board:visible piece")
        click_move(page, "e2", "e4")
        page.wait_for_timeout(600)
        check(page.locator(".cg-wrap:visible.orientation-black").count() == 1, "Brett dreht sich nach dem Zug zu Schwarz")
        check("Bernd (Schwarz) ist am Zug" in page.locator(".status:visible").inner_text(), "Schwarz ist am Zug")
        click_move(page, "e7", "e5", "black")
        page.wait_for_timeout(600)
        check(plies(page) == 2 and page.locator(".cg-wrap:visible.orientation-white").count() == 1, "beide Seiten ziehen am selben Brett")
        page.locator(".speicherstand:visible", has_text="gespeichert").wait_for(timeout=5000)
        check(True, "Partie am Brett automatisch gespeichert")
        page.screenshot(path=out / "21-mensch-lokal.png")
        page.get_by_role("button", name="Neue Partie").click()
        page.wait_for_selector("text=Laufende Partie")
        page.locator(".fortsetzen button", has_text="Fortsetzen").click()
        page.wait_for_selector("cg-board:visible piece")
        page.wait_for_timeout(300)
        check(plies(page) == 2, "laufende Partie am Brett fortgesetzt")
        page.get_by_role("button", name="Neue Partie").click()

        print("Mensch gegen Mensch online")
        page.wait_for_selector("text=Online mit Einladungslink")
        page.locator(".mensch label", has_text="ohne Uhr").locator("input").check()
        page.get_by_role("button", name="Einladungslink erstellen").click()
        page.wait_for_selector(".einladung input")
        link = page.locator(".einladung input").input_value()
        check("?spiel=" in link, "Einladungslink erstellt")
        page.screenshot(path=out / "22-einladung.png")
        gctx = browser.new_context(viewport={"width": 1100, "height": 800})
        g = gctx.new_page()
        g.on("console", lambda m: errors.append("Gast: " + m.text) if m.type == "error" else None)
        g.on("pageerror", lambda e: errors.append("Gast: " + str(e)))
        g.goto(link.replace("http://localhost/schach", a.base))
        g.wait_for_selector("text=lädt dich zu einer Partie ein")
        check(g.locator("text=Verwaltung").count() == 0, "Gast sieht keine Menüs")
        g.screenshot(path=out / "23-gast-einladung.png")
        g.get_by_label("Dein Name").fill("Gina")
        g.get_by_role("button", name="Mitspielen").click()
        g.wait_for_selector("cg-board piece")
        check(g.locator(".cg-wrap.orientation-black").count() == 1, "Gast spielt Schwarz, Brett gedreht")
        page.locator(".status:visible", has_text="Du bist am Zug.").wait_for(timeout=5000)
        click_move(page, "f2", "f3")
        g.wait_for_function("document.querySelectorAll('.notation td:not(.nr)')[0]?.innerText.trim() === 'f3'", timeout=5000)
        check(True, "Gast sieht den Zug des Gastgebers")
        click_move(g, "e7", "e5", "black")
        page.wait_for_function("[...document.querySelectorAll('.notation:not([hidden]) td:not(.nr)')].filter(e => e.offsetParent && e.innerText.trim()).length === 2", timeout=5000)
        check(True, "Gastgeber sieht den Zug des Gastes")
        click_move(page, "g2", "g4")
        g.wait_for_selector("text=Du bist am Zug.", timeout=5000)
        click_move(g, "d8", "h4", "black")
        page.locator(".status:visible", has_text="Schwarz gewinnt – Schachmatt").wait_for(timeout=5000)
        check(g.locator("text=Schwarz gewinnt – Schachmatt").count() == 1, "Matt auf beiden Seiten angezeigt")
        g.screenshot(path=out / "24-gast-matt.png")
        page.screenshot(path=out / "25-gastgeber-matt.png")
        check(g.get_by_role("button", name="Partie herunterladen (PGN)").count() == 1, "Gast kann die Partie herunterladen")
        gctx.close()
        page.get_by_role("button", name="Zur Übersicht").click()
        page.wait_for_selector("text=Deine Online-Partien")
        page.wait_for_timeout(500)
        check("0-1 · Schachmatt" in page.locator(".mensch .liste").inner_text(), "Übersicht zeigt das Ergebnis")
        page.goto(a.base + "/#/partien")
        page.fill("main.partien input[type=search]", "Gina")
        page.wait_for_timeout(800)
        check(page.locator("main.partien tbody tr", has_text="Mensch gegen Mensch").count() >= 1,
              "Online-Partie automatisch in „Meine Partien“")

        check(not errors, "keine Fehler in der Browser-Konsole" + (f": {errors}" if errors else ""))

        print("Handy")
        m = browser.new_page(viewport={"width": 390, "height": 844}, device_scale_factor=2, has_touch=True, is_mobile=True)
        login(m, a.base)
        m.wait_for_selector("#ng-title")
        m.screenshot(path=out / "04-handy-dialog.png")
        m.get_by_role("button", name="Partie starten").click()
        bw = m.locator("cg-board:visible").bounding_box()["width"]
        check(bw > 315, f"Brett auf dem Handy {bw:.0f} px breit (mit Bewertungsbalken daneben)")
        m.screenshot(path=out / "05-handy.png", full_page=True)
        m.goto(a.base + "/#/analyse")
        m.wait_for_selector("main.analyse:visible")
        m.locator("label.verbergen input").uncheck() if m.locator("label.verbergen input").is_checked() else None
        m.get_by_role("button", name="Partie laden (PGN / FEN)").click()
        long_pgn = " ".join(f"{i}. Sf3 Sf6 {i + 1}. Sg1 Sg8" for i in range(1, 40, 2))
        m.get_by_role("textbox", name="PGN einfügen").fill(long_pgn)
        m.get_by_role("button", name="PGN laden").click()
        m.wait_for_timeout(500)
        m.evaluate("window.scrollTo(0, 0)")
        m.wait_for_timeout(200)
        m.keyboard.press("End")  # ans Ende der langen Partie
        m.wait_for_timeout(300)
        for frm, to in (("b1", "c3"), ("b8", "c6")):
            click_move(m, frm, to)
            m.wait_for_timeout(300)
        check(m.evaluate("window.scrollY") == 0, "Handy: Brett bleibt beim Ziehen im Bild (Seite scrollt nicht)")
        nb = m.evaluate("""(() => { const n = document.querySelector('.analyse .baum'), z = n.querySelector('.zug.aktuell');
            const b = n.getBoundingClientRect(), r = z.getBoundingClientRect();
            return n.scrollTop > 0 && r.top >= b.top && r.bottom <= b.bottom })()""")
        check(nb, "Handy: Notation scrollt in ihrem Kasten mit")
        lage = m.evaluate("""(() => { const b = document.querySelector('main.analyse .board-wrap').getBoundingClientRect();
            const n = document.querySelector('main.analyse .navi-brett').getBoundingClientRect();
            return [n.top - b.bottom, n.bottom <= innerHeight, getComputedStyle(document.querySelector('main.analyse .navi-panel')).display] })()""")
        check(0 <= lage[0] < 20 and lage[1] and lage[2] == "none", f"Handy: Zugsteuerung direkt unter dem Brett im Bild {lage}")
        m.locator("main.analyse .navi:visible").get_by_role("button", name="Einen Halbzug zurück").click()
        m.wait_for_timeout(200)
        check(m.locator(".analyse .zug.aktuell").inner_text().endswith("c3"), "Handy: Zurück-Knopf unter dem Brett funktioniert")
        page.screenshot(path=out / "06-desktop.png")
        browser.close()

    print(f"\nAlle {ok_count} Prüfungen bestanden. Bildschirmfotos in {out}")


if __name__ == "__main__":
    main()
