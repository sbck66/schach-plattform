# Hinweise für Claude

- Betreiber: Sven, schreibt Deutsch. Oberfläche, Meldungen, Doku und Changelog auf Deutsch.
- Ziel-Hosting: 1blu Homepage Power (Shared Hosting, Apache, PHP 8.x, MySQL/MariaDB, kein SSH,
  kein Node auf dem Server). Alles muss per FTP-Upload + Browser einrichtbar sein.
- Adresse: https://sbck.de/schach (Unterordner neben einer bestehenden Seite; `.htaccess` nur in /schach).
- Auslieferung ausschließlich über Update-ZIPs (`tools/build.py`), siehe README „Release erstellen“.
  Nie Dateien unter `_intern/config.php`, `_intern/updates/`, `_intern/backups/` ausliefern.
- PHP: `declare(strict_types=1)`, Namespace `Schach\`, kein Framework, PDO mit Prepared Statements,
  jede Klasse beginnt mit `defined('SCHACH') || exit;`.
- Vor jedem Release `tests/e2e.py` gegen lokales Apache + MariaDB laufen lassen.
