<?php
declare(strict_types=1);

use Schach\{Auth, Config, Http, Layout, Log};

defined('SCHACH') || exit;

/*
 * Anmeldeseite der privaten Plattform. Wird von index.php eingebunden, solange man nicht angemeldet ist.
 */

$error = null;
$notice = null;

// Passwort vergessen: neues Passwort per FTP als _intern/passwort-neu.txt hochladen und diese Seite neu laden.
$resetFile = SCHACH_INTERN . '/passwort-neu.txt';
if (is_file($resetFile)) {
    $pw = trim((string) file_get_contents($resetFile));
    if (!@unlink($resetFile)) {
        $error = 'Die Datei passwort-neu.txt konnte nicht gelöscht werden. Bitte per FTP löschen; das Passwort wurde nicht geändert.';
    } elseif (mb_strlen($pw) < 10) {
        $error = 'Das Passwort in passwort-neu.txt war kürzer als 10 Zeichen und wurde nicht übernommen.';
    } else {
        Config::set('admin_hash', password_hash($pw, PASSWORD_DEFAULT));
        Auth::invalidateAll();
        Log::write('passwort', 'ok', 'Passwort per FTP-Datei zurückgesetzt, alle Geräte abgemeldet');
        $notice = 'Das Passwort aus passwort-neu.txt ist jetzt aktiv. Die Datei wurde gelöscht.';
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    $error = Auth::checkCsrf()
        ? Auth::attempt((string) ($_POST['password'] ?? ''), !empty($_POST['remember']))
        : 'Die Sitzung ist abgelaufen. Bitte erneut versuchen.';
    if ($error === null) {
        // Zurück zur aufgerufenen Seite der Verwaltung (nur ?p=…), sonst zur App.
        $p = (string) ($_POST['p'] ?? '');
        Http::redirect(Http::basePath() . (preg_match('/^[a-z]{1,20}$/', $p) && $p !== 'abmelden' ? '?p=' . $p : ''));
    }
}
$p = (string) ($_GET['p'] ?? $_POST['p'] ?? '');
Layout::$mainClass = 'anmelden';
Layout::page('Anmelden',
    ($error ? '<div class="meldung fehler">' . e($error) . '</div>' : '')
    . ($notice ? '<div class="meldung ok">' . e($notice) . '</div>' : '')
    . (isset($_GET['von']) ? '<div class="meldung ok">Die Verwaltung ist seit Version 2.0 Teil der Plattform. '
        . 'Nach dem Anmelden findest du sie oben im Menü unter „Verwaltung“.</div>' : '')
    . '<p class="hinweis">Diese Schachplattform ist privat.</p>'
    . '<form method="post" action="' . e(Http::basePath()) . '" class="formular">' . Auth::csrfField()
    . '<input type="hidden" name="action" value="login">'
    . (preg_match('/^[a-z]{1,20}$/', $p) ? '<input type="hidden" name="p" value="' . e($p) . '">' : '')
    . '<label>Passwort<input type="password" name="password" required autofocus autocomplete="current-password"></label>'
    . '<label class="haken"><input type="checkbox" name="remember" value="1"> Angemeldet bleiben (' . Auth::REMEMBER_DAYS . ' Tage)</label>'
    . '<button type="submit">Anmelden</button></form>');
