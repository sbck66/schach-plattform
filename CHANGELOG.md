# Änderungen

## 2.9.0

- **Bewertungsbalken auch beim Spielen**: Links neben dem Brett zeigt der Balken wie in der Analyse, wer besser
  steht (z. B. „+0,35“ oder „#3“). Bewertet wird, während du überlegst; rechnet der Computer, bleibt der
  letzte Wert stehen, damit sein Zug nicht gebremst wird. Nach Partieende zeigt der Balken das Ergebnis.
- Abschalten lässt er sich im Zahnrad unter „Sonstiges“ → „Bewertungsbalken beim Spielen“.
## 2.8.0

- Analyse auf **Handy und Tablet**: Die Zugsteuerung (Anfang, zurück, vor, Ende, Brett drehen) sitzt jetzt als
  eigene Leiste **direkt unter dem Brett** und ist immer zusammen mit dem Brett im Bild. Die Knöpfe sind dort
  etwas größer zum Tippen. Auf dem Tablet quer wird das Brett so bemessen, dass die Leiste noch darunter passt.
- Am Computer mit Maus bleibt die Steuerung wie bisher in der Seitenleiste.
## 2.7.0

- **Brettgröße einstellbar** wie bei lichess: In der rechten unteren Ecke des Brettrahmens sitzt ein Ziehgriff.
  Ziehen nach links/oben macht das Brett kleiner, nach rechts/unten größer. Das gilt für alle Bretter
  (Spielen, Analyse, Mensch gegen Mensch, Eröffnungen) und bleibt gespeichert.
- Doppelklick auf den Griff stellt wieder die automatische Größe ein. Mit der Tastatur: Griff anwählen,
  Pfeiltasten (mit Umschalt in größeren Schritten), Pos1 = automatisch.
## 2.6.2

- **Spielen ruckelt nicht mehr**: Beim Ziehen sprang die Seite, weil sich die Höhe einzelner Bereiche änderte
  (Eröffnungsbuch während des Ladens, Notation, Zeilen für Tipp und „Gespeichert“, geschlagene Figuren) und
  dadurch die Bildlaufleiste kam und ging, sodass auch das Brett kurz zuckte.
- Jetzt haben diese Bereiche eine feste Höhe, die Bildlaufleiste ist immer reserviert, und das Eröffnungsbuch
  zeigt die bisherige Tabelle, bis die neue geladen ist. Gilt auch für „Mensch gegen Mensch“.
## 2.6.1

- Das **Eröffnungsbuch** gibt es jetzt auch auf der Seite **Spielen**: Klick auf den Eröffnungsnamen (📖) unter
  „Computer · Stufe …“ blendet es ein und aus. Ein Klick auf einen Zug im Buch spielt ihn, wenn du am Zug bist;
  beim Überfahren zeigt ein Pfeil den Zug. Ein- und Ausblenden merkt sich die Seite getrennt von der Analyse.
## 2.6.0

- Analyse: Ein Klick auf den angezeigten **Eröffnungsnamen** (📖) blendet das **Eröffnungsbuch** ein, wie bei
  lichess. Die Tabelle zeigt jeden Zug mit Anteil, Anzahl Partien und Balken für Weiß / Remis / Schwarz
  sowie die Summe. Umschalten zwischen Meister- und Online-Partien.
- Klick auf einen Zug im Buch spielt ihn auf dem Analysebrett, beim Überfahren mit der Maus zeigt ein Pfeil
  den Zug. Ein zweiter Klick auf den Namen blendet das Buch wieder aus; die Einstellung bleibt erhalten.
- Ohne benannte Eröffnung (z. B. in der Grundstellung) heißt der Knopf einfach „Eröffnungsbuch“. Im Modus
  „Notation ausblenden“ bleibt das Buch verborgen.
## 2.5.0

- Analyse: Knopf **„Gegen Computer weiterspielen“**. Startet ab der Stellung, die gerade auf dem Analysebrett
  steht (auch einer selbst aufgebauten), eine Partie gegen den Computer. Im Dialog wie gewohnt Spielstärke,
  Farbe und Bedenkzeit wählen; vorgewählt ist die Seite, die am Zug ist.
- Die bisherigen Züge bleiben in der Notation stehen, „Zurücknehmen“ geht aber nur bis zur Ausgangsstellung.
- Die Partie wird wie jede Computerpartie automatisch in „Meine Partien“ gespeichert (Titel mit „ab Stellung“)
  und lässt sich fortsetzen.
## 2.4.0

- Analyse: **Stellung aufbauen**. Der Knopf öffnet einen Editor mit der aktuellen Stellung. Figur in der Leiste
  oberhalb bzw. unterhalb des Bretts wählen und auf Felder tippen (nochmal tippen entfernt sie); am Computer geht
  auch Ziehen aus der Leiste. „Verschieben“ bewegt Figuren frei, vom Brett ziehen oder „Entfernen“ löscht sie.
- Dazu: wer am Zug ist, Rochaderechte (nur wählbar, wenn König und Turm auf ihren Feldern stehen),
  „Grundstellung“, „Leeres Brett“, „Brett drehen“, FEN anzeigen und einfügen.
- Unmögliche Stellungen werden mit Begründung abgelehnt (z. B. fehlender König, Bauer auf der Grundreihe,
  Gegner steht im Schach). „Analysieren“ übernimmt die Stellung als neues Analysebrett; von dort geht es mit
  Zügen, Engine und Speichern wie gewohnt weiter.
## 2.3.3

- Analyse und Eröffnungen auf Tablet und Handy: Beim Ziehen und Blättern scrollt nur noch der Notationskasten
  mit, die Seite bleibt stehen. Das Brett springt dadurch nicht mehr aus dem Sichtfeld.
## 2.3.2

- Analyse: Schalter **„Notation ausblenden (Aufgaben lösen)“** unter dem Brett. Dann sind Notation,
  Kommentare und Engine verborgen, damit die Lösung einer geladenen Aufgabe nicht zu sehen ist. Die Aufgabe
  beginnt in der Ausgangsstellung. Ein Zug auf dem Brett wird mit der Lösung verglichen: richtig → der
  Gegenzug kommt automatisch, falsch → Hinweis und der Zug wird zurückgenommen. Mit ▶ lässt sich die Lösung
  Zug für Zug aufdecken. Der Schalter bleibt eingeschaltet, bis du ihn wieder ausschaltest.
- Behoben: seltene Fehlermeldungen in der Browser-Konsole, wenn man die Analyse verlässt, während die Engine
  einen Pfeil zeichnet.
## 2.3.1

- Analyse: eigene **Bemerkungen** zu jedem Zug. Zug in der Notation anklicken, Text ins Feld unter der
  Notation schreiben; er erscheint sofort kursiv in der Notation. Ohne gewählten Zug (ganz am Anfang) ist es
  eine Bemerkung zur ganzen Partie.
- Zeichen **!, ?, !!, ??, !?, ?!** per Knopf setzen; erneutes Klicken nimmt das Zeichen wieder weg.
- Bemerkungen und Zeichen werden mit „Speichern“ in „Meine Partien“ abgelegt und sind im PGN-Export enthalten.
## 2.3.0

- Neuer Bereich **Mensch gegen Mensch** im Menü:
  - **Am selben Gerät:** zwei Personen spielen abwechselnd, mit Namen, Schachuhr für beide Seiten und auf
    Wunsch automatischem Drehen des Bretts. Die Partie wird laufend in „Meine Partien“ gespeichert und lässt
    sich fortsetzen. Zurücknehmen, Remis und Aufgeben sind möglich.
  - **Online mit Einladungslink:** Du erstellst einen geheimen Link und schickst ihn deinem Gegner. Er braucht
    kein Konto, gibt nur seinen Namen ein und sieht ausschließlich diese eine Partie. Wahlweise mit Schachuhr
    (die Zeit führt der Server, nicht der Browser) oder ohne Uhr. Remis anbieten und Aufgeben auf beiden Seiten.
  - **Fernschach:** 1, 2, 3, 5, 7 oder 14 Tage pro Zug. Wer am Zug ist, bekommt eine E-Mail mit dem Link.
    Wer die Frist überschreitet, verliert.
- Jeder Zug wird auf dem Server nach den Schachregeln geprüft (inkl. Rochade, en passant, Umwandlung, Matt,
  Patt, Remisregeln).
- Beendete Online-Partien landen automatisch in „Meine Partien“ (Art „Mensch gegen Mensch“) und lassen sich
  von dort analysieren.
- Verwaltung → **Einstellungen**: dein Spielername (so sieht dich dein Gegner) und die E-Mail-Adresse für
  Benachrichtigungen, mit Knopf für eine Test-Mail.

## 2.2.0

- Hell/Dunkel-Modus: Schalter ☾/☀ oben rechts in der Kopfzeile. Im Zahnrad unter „Darstellung“ gibt es
  zusätzlich „Automatisch“ (wie dein System eingestellt ist, bisheriges Verhalten). Gilt auch für die
  Verwaltung und die Anmeldeseite.

## 2.1.1

- Eine PGN-Datei mit mehreren Partien (z. B. ein ganzes Turnier) wird beim Import in „Meine Partien“ jetzt
  **ein** Eintrag vom Typ „Sammlung“ statt vieler Einzelpartien. Beim Öffnen zeigt die Analyse wie gewohnt
  die Auswahl „Partie 37 von 44“.
- In der Analyse geladene Dateien mit mehreren Partien lassen sich mit „Alle … Partien als Sammlung speichern“
  ablegen. Ein einzelnes Analysebrett speicherst du weiter mit „Speichern“.
- „Meine Partien“: Knopf „Alle … Treffer löschen“ löscht alles, was zum Filter passt. So lassen sich z. B. die
  bisher einzeln importierten Partien (Filter „Importiert“) auf einmal entfernen.

## 2.1.0

- Neuer Bereich **Meine Partien**: alle gespeicherten Partien und Analysebretter mit Suche (Titel, Spieler,
  Eröffnung), Filter nach Art, Ergebnis und laufenden Partien, Umbenennen und Löschen.
- Partien gegen den Computer werden automatisch gespeichert, nach jedem Zug. Eine nicht beendete Partie lässt
  sich mit Uhr und Spielstufe fortsetzen: über „Meine Partien“ oder direkt im Dialog „Neue Partie“.
- Analyse: „Speichern“, „Speichern unter …“ und „Öffnen …“. Gespeichert werden alle Varianten und Kommentare.
  Ein Punkt hinter dem Titel zeigt ungespeicherte Änderungen. Strg+S speichert.
- PGN-Import ganzer Dateien (auch mit vielen Partien) nach „Meine Partien“ und Export als PGN-Datei:
  alle Partien oder nur die ausgewählten.
- Wird dieses Update zurückgesetzt, bleiben die gespeicherten Partien in der Datenbank erhalten und sind
  nach erneutem Einspielen wieder da.

## 2.0.0

- Die Plattform ist jetzt privat: Ohne Anmeldung ist nur noch die Anmeldeseite zu sehen. Spielen, Analyse,
  Eröffnungsdatenbank, Verwaltung, Schnittstellen und Quelltext gibt es nur nach Anmeldung mit deinem Passwort.
- „Angemeldet bleiben (30 Tage)“ auf der Anmeldeseite. Unter Verwaltung → Anmeldung siehst du, auf wie vielen
  Geräten das aktiv ist, und kannst dich überall abmelden. Ein neues Passwort meldet alle anderen Geräte ab.
- Brett und Verwaltung sind zusammengeführt: ein gemeinsames Menü mit Spielen, Analyse, Eröffnungen,
  Verwaltung und Abmelden. Die alte Adresse /schach/admin/ leitet nur noch weiter.
- Die Links zu Impressum und Datenschutz und die Einstellung dafür sind entfallen.
- Passwort vergessen: Datei `passwort-neu.txt` mit dem neuen Passwort per FTP nach `schach/_intern/` laden
  und die Seite neu laden (siehe Anleitung).
- Suchmaschinen werden angewiesen, nichts von der Plattform aufzunehmen.
- Nach dem Einspielen musst du dich einmal neu anmelden.

## 1.0.3

- Neue Kachel über der Zugnotation (Spielen und Analyse): links die geschlagenen weißen, rechts die geschlagenen
  schwarzen Steine und Figuren, dazu der Materialvorteil (z. B. „+3“) auf der Seite, die vorn liegt.
- Kann direkt auf 0.4.0 oder jede 1.0.x eingespielt werden und enthält alle Neuerungen seit 0.4.0.

## 1.0.2

- Beim Spielen gegen den Computer steht jetzt immer die gerade gespielte Eröffnung mit ECO-Code über
  „Du bist am Zug“.
- Kann direkt auf 0.4.0, 1.0.0 oder 1.0.1 eingespielt werden und enthält alle Neuerungen von 1.0.0 und 1.0.1.

## 1.0.1

- Mehr Bedenkzeiten, geordnet nach Bullet (1 + 0, 2 + 1), Blitz (3 + 0, 3 + 2, 5 + 0, 5 + 3), Schnellschach
  (10 + 0, 10 + 5, 15 + 10, 25 + 10) und Klassisch (30 + 0, 30 + 20, 45 + 45, 60 + 30, 90 + 30); Uhr mit Stunden.
- Kann direkt auf 0.4.0 oder 1.0.0 eingespielt werden und enthält alle Neuerungen von 1.0.0 (siehe unten).

## 1.0.0

- Einstellungen jetzt zentral über das Zahnrad oben rechts: Figurensatz, Brettfarbe, Töne und Anzeige der
  möglichen Züge gelten für alle Bereiche.
- Fünf Figurensätze zur Auswahl (Klassisch, Merida, MP-Chess, Chessnut, Fantasy), alle unter freier Lizenz.
- Links zu Impressum und Datenschutzerklärung unten auf jeder Seite; die Adressen werden in der Verwaltung
  unter „Einstellungen“ eingetragen.
- Der vollständige Quelltext jeder Version liegt zum Herunterladen bereit (GPL), verlinkt unter „Über diese Seite“.
- Datenschutzhinweis und Quellenangaben im Fenster „Über diese Seite“ ergänzt.

## 0.4.0

- Neue Ansicht „Eröffnungen“ (Eröffnungsdatenbank): zeigt für jede Stellung alle gespielten Züge mit Anzahl
  der Partien und Ergebnissen (Weiß-Sieg / Remis / Schwarz-Sieg). Ein Klick auf einen Zug führt ihn auf dem
  Brett aus; die drei häufigsten Züge werden als Pfeile angezeigt.
- Umschaltbar zwischen Meisterpartien (Turnierpartien, beide Spieler ab Elo 2200) und Online-Partien (Lichess).
- Eröffnungserkennung mit ECO-Code und deutschem Namen, z. B. „C65 Spanische Partie: Berliner Verteidigung“,
  auch in der Analyse. Suche nach Eröffnungen über Name oder ECO-Code.
- „In der Analyse öffnen“ übernimmt die Zugfolge in die Analyse.
- Verwaltung: neuer Bereich „Daten“ zum Einspielen von Datenpaketen. Der Import läuft stückweise in eine
  neue Tabelle; die alten Daten bleiben bis zum Abschluss aktiv. Datenpakete werden wie Updates geprüft
  (Prüfsummen je Block).
- Die Partiedaten kommen als eigenes Datenpaket (siehe Anleitung).

## 0.3.0

- Neue Ansicht „Analyse“ (oben im Menü umschaltbar; eine laufende Partie bleibt dabei erhalten).
- Partien im PGN-Format laden: einfügen oder als .pgn-Datei öffnen, auch mit vielen Partien, deutschen
  Figurenbuchstaben (K D T L S), 0-0 als Rochade und Dateien im Windows-Zeichensatz. Die Datei wird nur im
  Browser gelesen. Alternativ eine Stellung als FEN laden.
- Notation mit Nebenvarianten in Klammern, Kommentaren und Bewertungszeichen (!, ?, !? …); jeder Zug ist anklickbar.
- Navigation mit Knöpfen und Pfeiltasten (links/rechts: ein Halbzug, hoch/runter: Anfang/Ende), Brett drehen mit F.
- Eigene Züge auf dem Brett legen neue Varianten an; Varianten können nach oben geschoben oder gelöscht werden.
- Zuschaltbare Engine-Analyse: Bewertungsleiste neben dem Brett, Bewertung, Rechentiefe und beste Fortsetzung
  in deutscher Notation (anklickbar), bester Zug als Pfeil.
- „Partie analysieren“ übernimmt die eben gespielte Partie gegen den Computer in die Analyse.
- PGN kopieren oder als Datei speichern; die zuletzt bearbeitete Analyse bleibt im Browser erhalten.

## 0.2.0

- Spielen gegen den Computer (Stockfish 19 im Browser) in 6 Stufen von etwa 800 bis über 2500 Elo.
- Freie Farbwahl (Weiß, Schwarz, Zufall) und Bedenkzeiten: ohne Limit, Blitz 3+2 und 5+0, Rapid 10+0 und 15+10.
- Alle Schachregeln inklusive Rochade, en passant, Umwandlung, Patt, dreifacher Stellungswiederholung,
  50-Züge-Regel und ungenügendem Material.
- Ziehen per Ziehen-und-Loslassen oder Antippen von Start- und Zielfeld; letzter Zug, mögliche Zielfelder
  und Schach werden hervorgehoben; Töne für Zug, Schlagen, Schach und Spielende.
- Brett drehen, Zug zurücknehmen, Tipp mit Pfeil auf dem Brett, Aufgeben.
- Vier Brettfarben, darunter eine mit hohem Kontrast; Einstellungen bleiben im Browser gespeichert.

## 0.1.0

- Erste Version: Installer mit Systemprüfung, Admin-Bereich mit Anmeldung,
  Update-System mit automatischer Sicherung und Zurücksetzen, Wartungsmodus.
