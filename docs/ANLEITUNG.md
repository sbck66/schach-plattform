# Anleitung für den Betrieb auf 1blu

## Erstinstallation

1. **PHP-Version:** Im 1blu-Kundenmenü für sbck.de die neueste PHP-8-Version wählen (mindestens 8.2).
   Vorher prüfen, ob die bestehende Seite auf sbck.de damit läuft.
2. **SSL:** https://sbck.de muss mit gültigem Zertifikat laufen (Let's Encrypt im Kundenmenü).
3. **Datenbank:** Im Kundenmenü eine neue MySQL-Datenbank nur für die Schachplattform anlegen.
   Notieren: Datenbankserver (Host), Datenbankname, Benutzer, Passwort.
4. **Hochladen:** `schach-install-<version>.zip` auf dem eigenen Rechner entpacken. Es entsteht ein
   Ordner `schach`. Diesen mit FileZilla („FTP über TLS“) in den Ordner laden, in dem die Startseite
   von sbck.de liegt. Wichtig: auch die unsichtbaren `.htaccess`-Dateien mit hochladen
   (in FileZilla: Server → Anzeige versteckter Dateien erzwingen).
5. **Installer:** https://sbck.de/schach/install/ öffnen. Die Systemprüfung muss überall grün oder gelb
   sein, insbesondere „Interner Ordner von außen gesperrt“. Dann Datenbankdaten und dein
   Passwort (mindestens 10 Zeichen) eingeben und auf „Installieren“ klicken.
6. **Fertig:** Der Installer sperrt sich danach selbst. Unter https://sbck.de/schach mit dem Passwort
   anmelden. Die Verwaltung ist der Menüpunkt **Verwaltung** oben.

## Anmelden (ab 2.0)

Die Plattform ist privat. Ohne Anmeldung ist nur die Anmeldeseite zu sehen.

- **Angemeldet bleiben:** Haken auf der Anmeldeseite setzen. Dann bleibt das Gerät 30 Tage angemeldet,
  auch nach einem Neustart des Browsers. Ohne Haken endet die Anmeldung, wenn der Browser geschlossen wird
  oder 8 Stunden lang nichts passiert.
- **Überall abmelden:** Verwaltung → **Anmeldung** → „Überall abmelden“. Beendet alle Anmeldungen auf allen
  Geräten. Ein neues Passwort (ebenfalls unter Anmeldung) meldet alle anderen Geräte ab.
- **Passwort vergessen:** Eine Textdatei `passwort-neu.txt` mit dem neuen Passwort (mindestens 10 Zeichen)
  per FTP in den Ordner `schach/_intern/` laden und https://sbck.de/schach neu laden. Das Passwort ist dann
  aktiv, die Datei wird automatisch gelöscht und alle Geräte werden abgemeldet.

## Mensch gegen Mensch (ab 2.3)

- **Vorher einmal einstellen:** Verwaltung → **Einstellungen** → Spielername (so heißt du beim Gegner, sonst
  „Gastgeber“) und E-Mail-Adresse für Benachrichtigungen. Mit „Test-Mail senden“ prüfen, ob Mails ankommen
  (auch im Spam-Ordner nachsehen). Absender ist `schach@sbck.de`.
- **Online spielen:** Mensch gegen Mensch → „Einladungslink erstellen“ → Link kopieren und z. B. per
  Messenger schicken. Wer den Link hat, kann mitspielen; also nur an deinen Gegner geben. Eine Partie, die
  nicht mehr gebraucht wird, in der Liste mit ✕ löschen; der Link ist dann ungültig.
- **Fernschach:** Beim Erstellen „Fernschach“ und die Tage pro Zug wählen. Dein Gegner kann beim Beitreten
  seine E-Mail-Adresse angeben und wird dann benachrichtigt, wenn er am Zug ist. Die Frist wird geprüft, sobald
  einer von euch die Partie öffnet.

## Update einspielen

1. Unter https://sbck.de/schach anmelden → **Verwaltung** → **Updates**.
2. Die ZIP-Datei `schach-update-<version>.zip` auswählen und **Hochladen**.
   Ist sie größer als das angezeigte Upload-Limit, per FTP nach `schach/_intern/updates/` laden;
   sie erscheint dann in der Liste.
3. Auf der Prüfseite die **SHA-256-Prüfsumme** mit der mitgelieferten vergleichen und die Änderungen lesen.
4. **Jetzt einspielen** klicken. Die Seite ist dabei für einige Sekunden im Wartungsmodus.
   Vorher wird automatisch eine Sicherung angelegt. Schlägt etwas fehl, wird der alte Stand
   automatisch wiederhergestellt und der Fehler angezeigt.

Updates müssen nicht einzeln nacheinander eingespielt werden, wenn die Prüfseite keine
„Mindestversion“-Meldung zeigt.

## Update zurücksetzen

**Sicherungen** → beim zuletzt eingespielten Update auf **Zurücksetzen auf <version>** klicken.
Dateien und betroffene Datenbanktabellen werden auf den Stand vor dem Update gebracht.
Alte Sicherungen können dort auch gelöscht werden.

## Eröffnungsdatenbank einspielen (Datenpaket)

Die Partiedaten für die Ansicht „Eröffnungen“ kommen als eigenes Paket
`schach-eroeffnungen-<datenstand>.zip`. Es ersetzt beim Import die bisherigen Daten vollständig.

1. Zuerst das Programm-Update ab 0.4.0 einspielen (legt die Tabelle an).
2. Das Datenpaket wie ein Update hochladen. Es ist meist größer als das Upload-Limit:
   dann per FTP nach `schach/_intern/updates/` laden.
3. Verwaltung → **Daten** → Paket anklicken → Prüfsumme vergleichen → **Import starten**.
4. Das Fenster offen lassen, bis „Import abgeschlossen“ erscheint (je nach Größe einige Minuten).
   Die Seite bleibt währenddessen nutzbar; die alten Daten werden erst am Ende in einem Schritt ersetzt.
   Bricht die Verbindung ab, die Seite **Daten** neu laden: der Import läuft dort weiter, wo er war.
5. Danach kann das Datenpaket unter Updates/Daten gelöscht werden, um Platz zu sparen.

## Eröffnungsdatenbank aktualisieren (neues Datenpaket bauen)

Ein- bis zweimal im Jahr reicht. Das Paket wird auf dem Mac gebaut, im Ordner `Dokumente/schach`.

1. Im Finder `Dokumente/schach` öffnen und **„Eröffnungen aktualisieren.command“** doppelklicken.
   Beim allerersten Mal fragt macOS evtl. nach: Rechtsklick → **Öffnen** → **Öffnen**.
2. Ein Terminal-Fenster zeigt den Fortschritt. Es lädt die Lichess-Partien des vorletzten Monats
   (2 Mio. Partien, Elo-Schnitt ab 1600, ohne Bullet) und alle Meisterpartien aus „The Week in Chess“ ab
   Ausgabe 920 (beide Elo ab 2200) und zählt daraus für jede Stellung die gespielten Züge und Ergebnisse.
   Dauer insgesamt etwa 2–3 Stunden; der Mac geht in der Zeit nicht in den Ruhezustand.
   Wurde in den letzten 14 Tagen schon geladen, fragt das Fenster, ob die Downloads wiederverwendet werden
   sollen (Enter = ja). Das spart Zeit, wenn ein Lauf abgebrochen ist.
3. Am Ende öffnet sich der Finder mit `Datenpakete/schach-eroeffnungen-JJJJ.MM.zip`. Dieses Paket einspielen
   wie im Abschnitt oben beschrieben (FTP nach `schach/_intern/updates/`, dann Verwaltung → Daten).
4. Bei einem Fehler steht das Protokoll in `werkzeuge/protokoll-JJJJ.MM.txt`.

Die Downloads (`werkzeuge/*.tsv.gz`, zusammen ca. 300 MB) und alte Pakete in `Datenpakete/` dürfen danach
gelöscht werden.

## Wenn etwas klemmt

- **Seite zeigt dauerhaft „Wartungspause“:** Auf der Wartungsseite den Link zur Verwaltung nehmen
  (oder https://sbck.de/schach/?p=home öffnen) → Übersicht → „Wartungsmodus ausschalten“.
  Notfalls per FTP die Datei `schach/_intern/maintenance.flag` löschen.
- **Passwort vergessen:** siehe „Anmelden“ oben (Datei `passwort-neu.txt`).
- **Protokoll:** Verwaltung → Protokoll zeigt alle Updates, Rücksetzungen und Fehlversuche beim Anmelden.
