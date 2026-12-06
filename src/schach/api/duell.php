<?php
declare(strict_types=1);

use Schach\{Auth, Config, Db, Duelle, Http, Maintenance};

require __DIR__ . '/../_intern/app/bootstrap.php';

/*
 * Mensch gegen Mensch online (Einladungslink und Fernschach).
 *
 * Gast (ohne Anmeldung, nur mit dem geheimen Token aus dem Link):
 *   GET  api/duell.php?t=<token>                          -> Stand der Partie
 *   POST {"t":"<token>","aktion":"beitreten"|"ziehen"|"aufgeben"|"remis", …}
 * Betreiber (angemeldet, Kopf X-CSRF-Token bei POST):
 *   GET  api/duell.php?aktion=liste | ?id=<id>
 *   POST {"aktion":"erstellen"|"ziehen"|"aufgeben"|"remis"|"abbrechen"|"loeschen"|"verknuepfen", "id":…}
 */

if (!Config::exists() || Maintenance::active()) {
    Http::json(['error' => 'Die Plattform wird gerade gewartet. Bitte gleich noch einmal versuchen.'], 503);
}

$d = new Duelle(Db::get());
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$in = [];
if ($post) {
    $in = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($in)) {
        Http::json(['error' => 'Ungültige Anfrage.'], 400);
    }
}
$token = (string) ($post ? ($in['t'] ?? '') : ($_GET['t'] ?? ''));

try {
    // ---------- Gast ----------
    if ($token !== '') {
        $row = $d->byToken($token);
        if (!$row) {
            Http::json(['error' => 'Diese Einladung gibt es nicht (mehr).'], 404);
        }
        $farbe = $row['host_farbe'] === 'w' ? 'b' : 'w';
        if (!$post) {
            Http::json(['partie' => $d->ansicht($d->pruefeZeit($row), 'gast')]);
        }
        $aktion = (string) ($in['aktion'] ?? '');
        if (!in_array($aktion, ['beitreten', 'ziehen', 'aufgeben', 'remis'], true)) {
            Http::json(['error' => 'Unbekannte Aktion.'], 400);
        }
        if ($aktion !== 'beitreten' && (string) $row['gast_name'] === '') {
            Http::json(['error' => 'Bitte zuerst deinen Namen eingeben.'], 400);
        }
        $r = $d->atomar((int) $row['id'], fn(array $r) => match ($aktion) {
            'beitreten' => $d->beitreten($r, (string) ($in['name'] ?? ''), (string) ($in['email'] ?? '')),
            'ziehen' => $d->ziehen($r, $farbe, (string) ($in['uci'] ?? ''), isset($in['ply']) ? (int) $in['ply'] : null),
            'aufgeben' => $d->aufgeben($r, $farbe),
            'remis' => $d->remis($r, $farbe, (string) ($in['was'] ?? '')),
        });
        Http::json(['partie' => $d->ansicht($r, 'gast')]);
    }

    // ---------- Betreiber ----------
    Auth::requireApi();
    if (!$post) {
        if (($_GET['aktion'] ?? '') === 'liste') {
            Http::json(['partien' => $d->liste()]);
        }
        Http::json(['partie' => $d->ansicht($d->pruefeZeit($d->byId((int) ($_GET['id'] ?? 0))), 'host')]);
    }
    if (!Auth::checkCsrf()) {
        Http::json(['error' => 'Die Sitzung ist abgelaufen. Bitte die Seite neu laden.', 'login' => true], 403);
    }
    $aktion = (string) ($in['aktion'] ?? '');
    $id = (int) ($in['id'] ?? 0);
    switch ($aktion) {
        case 'erstellen':
            Http::json(['partie' => $d->ansicht($d->erstellen($in), 'host')]);
        case 'loeschen':
            $d->loeschen($id);
            Http::json(['ok' => true]);
        case 'verknuepfen':
            $d->verknuepfen($id, (int) ($in['partie_id'] ?? 0));
            Http::json(['ok' => true]);
        case 'ziehen':
        case 'aufgeben':
        case 'remis':
        case 'abbrechen':
            $r = $d->atomar($id, function (array $r) use ($d, $aktion, $in) {
                $farbe = (string) $r['host_farbe'];
                return match ($aktion) {
                    'ziehen' => $d->ziehen($r, $farbe, (string) ($in['uci'] ?? ''), isset($in['ply']) ? (int) $in['ply'] : null),
                    'aufgeben' => $d->aufgeben($r, $farbe),
                    'remis' => $d->remis($r, $farbe, (string) ($in['was'] ?? '')),
                    'abbrechen' => $d->abbrechen($r),
                };
            });
            Http::json(['partie' => $d->ansicht($r, 'host')]);
        default:
            Http::json(['error' => 'Unbekannte Aktion.'], 400);
    }
} catch (InvalidArgumentException | RuntimeException $e) {
    Http::json(['error' => $e->getMessage()], 400);
}
