<?php
declare(strict_types=1);

use Schach\{Auth, Config, Db, Http, Partien};

require __DIR__ . '/../_intern/app/bootstrap.php';

/*
 * Gespeicherte Partien (nur nach Anmeldung).
 *   GET  api/partien.php?aktion=liste&q=&art=&ergebnis=&laufend=1&seite=0
 *   GET  api/partien.php?aktion=laden&id=…
 *   GET  api/partien.php?aktion=export[&ids=1,2,3]      -> PGN-Datei
 *   POST (JSON, Kopfzeile X-CSRF-Token) {"aktion":"speichern"|"umbenennen"|"loeschen"|"loeschen_filter"|"import", …}
 */

if (!Config::exists()) {
    Http::json(['error' => 'Nicht installiert.'], 503);
}
Auth::requireApi();

$db = Db::get();
$p = new Partien($db);

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $aktion = (string) ($_GET['aktion'] ?? 'liste');
        if ($aktion === 'liste') {
            Http::json($p->liste([
                'q' => (string) ($_GET['q'] ?? ''),
                'art' => (string) ($_GET['art'] ?? ''),
                'ergebnis' => (string) ($_GET['ergebnis'] ?? ''),
                'laufend' => !empty($_GET['laufend']),
                'seite' => (int) ($_GET['seite'] ?? 0),
            ]));
        }
        if ($aktion === 'laden') {
            $row = $p->laden((int) ($_GET['id'] ?? 0));
            $row ? Http::json(['partie' => $row]) : Http::json(['error' => 'Die Partie gibt es nicht.'], 404);
        }
        if ($aktion === 'export') {
            $ids = array_filter(explode(',', (string) ($_GET['ids'] ?? '')), 'strlen');
            header('Content-Type: application/x-chess-pgn; charset=utf-8');
            header('Content-Disposition: attachment; filename="meine-partien-' . date('Y-m-d') . '.pgn"');
            header('Cache-Control: private, no-store');
            foreach ($p->export(array_map('intval', $ids)) as $chunk) {
                echo $chunk;
            }
            exit;
        }
        Http::json(['error' => 'Unbekannte Aktion.'], 400);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        Http::json(['error' => 'Methode nicht erlaubt.'], 405);
    }
    // CSRF: Token aus dem <meta name="csrf"> der App im Kopf X-CSRF-Token
    if (!Auth::checkCsrf()) {
        Http::json(['error' => 'Die Sitzung ist abgelaufen. Bitte die Seite neu laden.', 'login' => true], 403);
    }
    $raw = (string) file_get_contents('php://input');
    if ($raw === '' && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        Http::json(['error' => 'Die Datei ist zu groß für den Server (Limit '
            . Http::formatBytes(Http::iniBytes('post_max_size')) . ').'], 413);
    }
    $in = json_decode($raw, true);
    if (!is_array($in)) {
        Http::json(['error' => 'Ungültige Anfrage.'], 400);
    }
    switch ((string) ($in['aktion'] ?? '')) {
        case 'speichern':
            $id = $p->speichern($in);
            Http::json(['id' => $id, 'partie' => $p->laden($id)]);
        case 'umbenennen':
            $p->umbenennen((int) ($in['id'] ?? 0), (string) ($in['titel'] ?? ''));
            Http::json(['ok' => true]);
        case 'loeschen':
            Http::json(['geloescht' => $p->loeschen(array_values((array) ($in['ids'] ?? [])))]);
        case 'loeschen_filter':
            $f = (array) ($in['filter'] ?? []);
            Http::json(['geloescht' => $p->loeschenFilter([
                'q' => (string) ($f['q'] ?? ''),
                'art' => (string) ($f['art'] ?? ''),
                'ergebnis' => (string) ($f['ergebnis'] ?? ''),
                'laufend' => !empty($f['laufend']),
            ])]);
        case 'import':
            $list = $in['partien'] ?? null;
            if (!is_array($list) || count($list) > 500) {
                Http::json(['error' => 'Höchstens 500 Partien pro Anfrage.'], 400);
            }
            Http::json(['importiert' => $p->importieren(array_values($list))]);
        default:
            Http::json(['error' => 'Unbekannte Aktion.'], 400);
    }
} catch (InvalidArgumentException | RuntimeException $e) {
    Http::json(['error' => $e->getMessage()], 400);
}
