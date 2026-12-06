<?php
declare(strict_types=1);
/*
 * Prüft die Schachregeln des Servers (Regeln.php) mit bekannten Perft-Zahlen und Partie-Enden.
 *   php tests/regeln_test.php
 */
require __DIR__ . '/../src/schach/_intern/app/bootstrap.php';

use Schach\Regeln;

$fails = 0;
$ok = 0;
function check(bool $c, string $msg): void
{
    global $fails, $ok;
    if ($c) {
        $ok++;
        echo "  ok  $msg\n";
    } else {
        $fails++;
        echo "FEHLER: $msg\n";
    }
}

// Perft-Werte von https://www.chessprogramming.org/Perft_Results
$cases = [
    [Regeln::START, [1 => 20, 2 => 400, 3 => 8902, 4 => 197281]],
    ['r3k2r/p1ppqpb1/bn2pnp1/3PN3/1p2P3/2N2Q1p/PPPBBPPP/R3K2R w KQkq - 0 1', [1 => 48, 2 => 2039, 3 => 97862]],
    ['8/2p5/3p4/KP5r/1R3p1k/8/4P1P1/8 w - - 0 1', [1 => 14, 2 => 191, 3 => 2812, 4 => 43238]],
    ['r3k2r/Pppp1ppp/1b3nbN/nP6/BBP1P3/q4N2/Pp1P2PP/R2Q1RK1 w kq - 0 1', [1 => 6, 2 => 264, 3 => 9467]],
    ['rnbq1k1r/pp1Pbppp/2p5/8/2B5/8/PPP1NnPP/RNBQK2R w KQ - 1 8', [1 => 44, 2 => 1486, 3 => 62379]],
    ['r4rk1/1pp1qppp/p1np1n2/2b1p1B1/2B1P1b1/P1NP1N2/1PP1QPPP/R4RK1 w - - 0 10', [1 => 46, 2 => 2079, 3 => 89890]],
];
foreach ($cases as [$fen, $want]) {
    $p = Regeln::fromFen($fen);
    foreach ($want as $d => $n) {
        $t = microtime(true);
        $got = $p->perft($d);
        check($got === $n, sprintf('Perft %d = %d (%s…) %.1f s', $d, $got, substr($fen, 0, 20), microtime(true) - $t));
    }
}

$r = Regeln::replay(Regeln::START, ['f2f3', 'e7e5', 'g2g4', 'd8h4']);
check($r['ende'] === ['ergebnis' => '0-1', 'grund' => 'matt'], 'Narrenmatt erkannt');
$r = Regeln::replay('7k/5Q2/6K1/8/8/8/8/8 w - - 0 1', ['f7f8']);
check($r['ende'] === ['ergebnis' => '1-0', 'grund' => 'matt'], 'Damenmatt');
$r = Regeln::replay('7k/8/5QK1/8/8/8/8/8 w - - 0 1', ['f6f7']);
check($r['ende'] === ['ergebnis' => '1/2-1/2', 'grund' => 'patt'], 'Patt erkannt');
$r = Regeln::replay(Regeln::START, ['g1f3', 'g8f6', 'f3g1', 'f6g8', 'g1f3', 'g8f6', 'f3g1', 'f6g8']);
check($r['ende'] === ['ergebnis' => '1/2-1/2', 'grund' => 'wiederholung'], 'dreifache Wiederholung');
$r = Regeln::replay('8/8/8/4k3/8/8/3nK3/8 w - - 0 1', ['e2d2']);
check($r['ende'] === ['ergebnis' => '1/2-1/2', 'grund' => 'material'], 'ungenügendes Material nach Schlagen');
$p = Regeln::fromFen('r3k2r/8/8/8/8/8/8/R3K2R w KQkq - 0 1');
check($p->play('e1h1') && $p->board[5] === 'R' && $p->board[6] === 'K', 'Rochade auch als e1h1');
$p = Regeln::fromFen(Regeln::START);
check(!$p->play('e2e5') && !$p->play('e7e5') && !$p->play('x') && $p->play('e2e4'), 'illegale Züge abgelehnt');
$p = Regeln::fromFen('4k3/P7/8/8/8/8/8/4K3 w - - 0 1');
check($p->play('a7a8n') && $p->board[56] === 'N', 'Umwandlung in Springer');
$p = Regeln::fromFen('4k3/8/8/3pP3/8/8/8/4K3 w - d6 0 1');
check($p->play('e5d6') && $p->board[35] === '', 'en passant');
check(!Regeln::fromFen('4k3/8/8/8/8/8/8/4K1N1 w - - 0 1')->canMate('w') && Regeln::fromFen('4k3/8/8/8/8/8/8/4K1R1 w - - 0 1')->canMate('w'), 'Mattmaterial');
try {
    Regeln::fromFen('8/8/8/8/8/8/8/8 w - - 0 1');
    check(false, 'Stellung ohne König abgelehnt');
} catch (InvalidArgumentException) {
    check(true, 'Stellung ohne König abgelehnt');
}

echo $fails ? "\n$fails Fehler.\n" : "\nAlle $ok Prüfungen bestanden.\n";
exit($fails ? 1 : 0);
