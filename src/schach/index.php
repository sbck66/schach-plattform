<?php
declare(strict_types=1);

use Schach\{Auth, Config, Http, Layout, Maintenance};

require __DIR__ . '/_intern/app/bootstrap.php';

/*
 * Einziger Einstieg der privaten Plattform:
 *   nicht angemeldet      -> Anmeldeseite
 *   ?p=abmelden           -> abmelden
 *   ?p=quelltext          -> Quelltext-ZIP (GPL)
 *   ?p=<seite> oder POST  -> Verwaltung
 *   sonst                 -> App (Spielen, Analyse, Eröffnungen)
 */

if (!Config::exists()) {
    header('Location: install/', true, 302);
    exit;
}
Http::requireHttps((bool) Config::get('force_https', false));

$page = (string) ($_GET['p'] ?? '');
$post = $_SERVER['REQUEST_METHOD'] === 'POST';

try {
    $loggedIn = Auth::loggedIn();
} catch (Throwable $e) {
    // Datenbank nicht erreichbar oder Update läuft gerade
    if (Maintenance::active()) {
        Maintenance::renderPage();
        exit;
    }
    throw $e;
}

if (!$loggedIn) {
    $action = (string) ($_POST['action'] ?? '');
    if ($post && $action !== 'login') {
        if (in_array($action, ['data_step', 'data_finish'], true)) {
            Http::json(['error' => 'Abgemeldet. Bitte neu anmelden.', 'login' => true], 401);
        }
        Http::redirect(Http::basePath());
    }
    require SCHACH_INTERN . '/seiten/anmeldung.php';
    exit;
}

if ($page === 'abmelden') {
    Auth::logout();
    Http::redirect(Http::basePath());
}

if ($page === 'quelltext') {
    $zip = __DIR__ . '/quelltext/schach-plattform-quelltext.zip';
    if (!is_file($zip)) {
        http_response_code(404);
        exit('Quelltext nicht gefunden.');
    }
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="schach-plattform-quelltext.zip"');
    header('Content-Length: ' . filesize($zip));
    header('Cache-Control: private, no-store');
    readfile($zip);
    exit;
}

if ($page !== '' || $post) {
    Layout::$appNav = true;
    require SCHACH_INTERN . '/seiten/verwaltung.php';
    exit;
}

if (Maintenance::active()) {
    Maintenance::renderPage();
    exit;
}

$app = __DIR__ . '/app.html';
if (!is_file($app)) {
    http_response_code(500);
    exit('app.html fehlt. Bitte das Installationspaket vollständig hochladen.');
}
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: SAMEORIGIN');
// Das CSRF-Token für Schnittstellen, die etwas ändern (ab 2.1: Partien speichern).
echo str_replace('</head>', '<meta name="csrf" content="' . e(Auth::csrfToken()) . '"></head>', (string) file_get_contents($app));
