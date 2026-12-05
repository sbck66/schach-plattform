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
   sein, insbesondere „Interner Ordner von außen gesperrt“. Dann Datenbankdaten und ein
   Admin-Passwort (mindestens 10 Zeichen) eingeben und auf „Installieren“ klicken.
6. **Fertig:** Der Installer sperrt sich danach selbst. Die Verwaltung liegt unter
   https://sbck.de/schach/admin/

## Update einspielen

1. Unter https://sbck.de/schach/admin/ anmelden → **Updates**.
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

## Wenn etwas klemmt

- **Seite zeigt dauerhaft „Wartungspause“:** In der Verwaltung → Übersicht → „Wartungsmodus ausschalten“.
  Notfalls per FTP die Datei `schach/_intern/maintenance.flag` löschen.
- **Admin-Passwort vergessen:** Per FTP `schach/_intern/config.php` herunterladen, sichern, und
  mir Bescheid geben; ich schicke ein kleines Skript zum Zurücksetzen.
- **Protokoll:** Verwaltung → Protokoll zeigt alle Updates, Rücksetzungen und Fehlversuche beim Anmelden.
