<?php
declare(strict_types=1);

use Schach\{Auth, Config, DataImport, Db, Http, Maintenance};

require __DIR__ . '/../_intern/app/bootstrap.php';

/*
 * Zugstatistik der Eröffnungsdatenbank.
 *   GET api/explorer.php?fen=<FEN>&quelle=meister|online
 * Antwort: {"moves":[{"uci":"e2e4","white":..,"draws":..,"black":..,"elo":..}], "total":.., "daten":"2026.12"}
 */

if (!Config::exists()) {
    Http::json(['error' => 'Nicht installiert.'], 503);
}
Auth::requireApi();

$fen = trim((string) ($_GET['fen'] ?? ''));
$quelle = (string) ($_GET['quelle'] ?? 'online');
$source = match ($quelle) {
    'meister' => 1,
    'online' => 2,
    default => Http::json(['error' => 'Unbekannte Quelle.'], 400),
};

$f = preg_split('/\s+/', $fen) ?: [];
if (count($f) < 4
    || !preg_match('#^[pnbrqkPNBRQK1-8]{1,8}(/[pnbrqkPNBRQK1-8]{1,8}){7}$#', $f[0])
    || !preg_match('/^[wb]$/', $f[1])
    || !preg_match('/^(-|K?Q?k?q?)$/', $f[2]) || $f[2] === ''
    || !preg_match('/^(-|[a-h][36])$/', $f[3])) {
    Http::json(['error' => 'Ungültige FEN.'], 400);
}
$key = unpack('J', substr(sha1("$f[0] $f[1] $f[2] $f[3]", true), 0, 8))[1];

if (!Config::exists() || Maintenance::active()) {
    Http::json(['moves' => [], 'total' => 0, 'daten' => null]);
}

try {
    $db = Db::get();
    $st = $db->prepare('SELECT move, white, draws, black, avg_elo FROM explorer_move
        WHERE source = ? AND pos_key = ? ORDER BY white + draws + black DESC LIMIT 40');
    $st->bindValue(1, $source, PDO::PARAM_INT);
    $st->bindValue(2, $key, PDO::PARAM_INT);
    $st->execute();
    $moves = [];
    $total = 0;
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$m, $w, $d, $b, $elo]) {
        $moves[] = ['uci' => $m, 'white' => (int) $w, 'draws' => (int) $d, 'black' => (int) $b, 'elo' => (int) $elo];
        $total += (int) $w + (int) $d + (int) $b;
    }
    $info = DataImport::setting($db, DataImport::INFO);
} catch (Throwable) {
    Http::json(['moves' => [], 'total' => 0, 'daten' => null]);
}

Http::json(['moves' => $moves, 'total' => $total, 'daten' => $info['version'] ?? null], 200, 'private, max-age=3600');
