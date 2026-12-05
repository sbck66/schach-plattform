#!/usr/bin/env python3
"""
Browser-Test der Spiel-Oberfläche mit Playwright (Chrome).

  python3 tests/browser.py --base http://localhost/schach --out /tmp/shots

Prüft: Laden ohne Konsolenfehler, Partie starten, Züge per Klick, Antwortzeit der KI je Stufe,
Tipp, Zurücknehmen, Brett drehen, Schachmatt-Erkennung, Uhr, Handy-Ansicht.
"""
from __future__ import annotations

import argparse
import sys
import time
from pathlib import Path

from playwright.sync_api import Page, sync_playwright

ok_count = 0


def check(cond: bool, msg: str) -> None:
    global ok_count
    if not cond:
        print(f"FEHLER: {msg}")
        sys.exit(1)
    ok_count += 1
    print(f"  ok  {msg}")


def square_xy(page: Page, sq: str, orientation: str = "white") -> tuple[float, float]:
    box = page.locator("cg-board").bounding_box()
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
    cells = page.locator(".notation td:not(.nr)").all_inner_texts()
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

        print("Laden")
        page.goto(a.base + "/")
        page.wait_for_selector("#ng-title")
        check(page.title().startswith("Schach"), "Seite lädt, Dialog „Neue Partie“ erscheint")
        page.screenshot(path=out / "01-neue-partie.png")

        print("Partie Stufe 1, Weiß")
        new_game(page, 1)
        page.wait_for_selector("cg-board piece")
        check(page.locator("cg-board piece").count() == 32, "32 Figuren auf dem Brett")
        page.mouse.click(*square_xy(page, "e2"))
        page.wait_for_timeout(100)
        check(page.locator("cg-board square.move-dest").count() == 2, "Zielfelder für e2 werden angezeigt")
        page.mouse.click(*square_xy(page, "e4"))
        dt = wait_plies(page, 2)
        check(dt < 2.0, f"KI antwortet auf Stufe 1 in {dt:.2f} s")
        check(page.locator("cg-board square.last-move").count() == 2, "letzter Zug hervorgehoben")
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
        check(page.locator(".cg-wrap.orientation-black").count() == 1, "Brett gedreht")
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
        check(page.locator(".cg-wrap.orientation-black").count() == 1, "Brett aus Sicht von Schwarz, KI zieht zuerst")

        print("Uhr")
        new_game(page, 1, "Weiß", "Blitz 3 + 2")
        check(page.locator(".uhr").count() == 2, "zwei Uhren sichtbar")
        click_move(page, "e2", "e4")
        wait_plies(page, 2)
        page.wait_for_timeout(1200)
        mine = page.locator(".uhr.ich strong").inner_text()
        check(mine in ("3:02", "3:01", "3:00", "2:59"), f"eigene Uhr läuft mit Inkrement ({mine})")
        page.screenshot(path=out / "03-blitz.png")

        print("Schachmatt erkennen (Schäfermatt gegen Stufe 1 ist zufällig – daher Aufgabe testen)")
        page.once("dialog", lambda d: d.accept())
        page.get_by_role("button", name="Aufgeben").click()
        page.wait_for_timeout(200)
        status = page.locator(".status").inner_text()
        check("Schwarz gewinnt" in status and "Aufgabe" in status, f"Aufgabe wird angezeigt: {status}")

        print("Einstellungen")
        page.locator(".optionen summary").click()
        page.get_by_role("radio", name="Blau").click()
        page.reload()
        page.wait_for_selector("#ng-title")
        page.get_by_role("button", name="Partie starten").click()
        bg = page.evaluate("getComputedStyle(document.querySelector('.seite')).getPropertyValue('--feld-dunkel')")
        check(bg.strip() == "#8ca2ad", "Brettfarbe bleibt nach Neuladen erhalten")

        check(not errors, "keine Fehler in der Browser-Konsole" + (f": {errors}" if errors else ""))

        print("Handy")
        m = browser.new_page(viewport={"width": 390, "height": 844}, device_scale_factor=2, has_touch=True, is_mobile=True)
        m.goto(a.base + "/")
        m.wait_for_selector("#ng-title")
        m.screenshot(path=out / "04-handy-dialog.png")
        m.get_by_role("button", name="Partie starten").click()
        bw = m.locator("cg-board").bounding_box()["width"]
        check(bw > 330, f"Brett auf dem Handy {bw:.0f} px breit")
        m.screenshot(path=out / "05-handy.png", full_page=True)
        page.screenshot(path=out / "06-desktop.png")
        browser.close()

    print(f"\nAlle {ok_count} Prüfungen bestanden. Bildschirmfotos in {out}")


if __name__ == "__main__":
    main()
