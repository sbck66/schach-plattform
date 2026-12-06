<?php
declare(strict_types=1);

use Schach\{Auth, Http, Layout};

defined('SCHACH') || exit;

/*
 * Anmeldeseite der privaten Plattform. Wird von index.php eingebunden, solange man nicht angemeldet ist.
 */

$error = null;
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
    . '<p class="hinweis">Diese Schachplattform ist privat.</p>'
    . '<form method="post" action="' . e(Http::basePath()) . '" class="formular">' . Auth::csrfField()
    . '<input type="hidden" name="action" value="login">'
    . (preg_match('/^[a-z]{1,20}$/', $p) ? '<input type="hidden" name="p" value="' . e($p) . '">' : '')
    . '<label>Passwort<input type="password" name="password" required autofocus autocomplete="current-password"></label>'
    . '<label class="haken"><input type="checkbox" name="remember" value="1"> Angemeldet bleiben (' . Auth::REMEMBER_DAYS . ' Tage)</label>'
    . '<button type="submit">Anmelden</button></form>');
