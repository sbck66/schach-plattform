<?php
declare(strict_types=1);

namespace Schach;

defined('SCHACH') || exit;

/**
 * Schachregeln für Online-Partien: Stellung aus FEN, legale Züge (UCI, Rochade als e1g1),
 * Zug ausführen, Schach/Matt/Patt und Remisregeln. Der Server prüft damit jeden Zug selbst.
 *
 * Felder: 0 = a1, 7 = h1, 56 = a8, 63 = h8. Figuren: PNBRQK (Weiß), pnbrqk (Schwarz), '' leer.
 */
final class Regeln
{
    public const START = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';

    private const KNIGHT = [[1, 2], [2, 1], [2, -1], [1, -2], [-1, -2], [-2, -1], [-2, 1], [-1, 2]];
    private const KING = [[1, 0], [1, 1], [0, 1], [-1, 1], [-1, 0], [-1, -1], [0, -1], [1, -1]];
    private const ROOK = [[1, 0], [-1, 0], [0, 1], [0, -1]];
    private const BISHOP = [[1, 1], [1, -1], [-1, 1], [-1, -1]];

    /** @var array<int,string> */
    public array $board = [];
    /** 'w' oder 'b' */
    public string $turn = 'w';
    /** z. B. "KQkq" oder "" */
    public string $castling = '';
    /** Feld hinter einem Doppelschritt oder -1 */
    public int $ep = -1;
    public int $halfmove = 0;
    public int $fullmove = 1;

    public static function fromFen(string $fen): self
    {
        $f = preg_split('/\s+/', trim($fen)) ?: [];
        if (count($f) < 4) {
            throw new \InvalidArgumentException('Ungültige FEN.');
        }
        $p = new self();
        $p->board = array_fill(0, 64, '');
        $rows = explode('/', $f[0]);
        if (count($rows) !== 8) {
            throw new \InvalidArgumentException('Ungültige FEN.');
        }
        foreach ($rows as $i => $row) {
            $rank = 7 - $i;
            $file = 0;
            foreach (str_split($row) as $ch) {
                if (ctype_digit($ch)) {
                    $file += (int) $ch;
                } elseif (strpos('PNBRQKpnbrqk', $ch) !== false && $file < 8) {
                    $p->board[$rank * 8 + $file] = $ch;
                    $file++;
                } else {
                    throw new \InvalidArgumentException('Ungültige FEN.');
                }
            }
            if ($file !== 8) {
                throw new \InvalidArgumentException('Ungültige FEN.');
            }
        }
        $p->turn = $f[1] === 'b' ? 'b' : 'w';
        $p->castling = $f[2] === '-' ? '' : preg_replace('/[^KQkq]/', '', $f[2]);
        $p->ep = $f[3] !== '-' && preg_match('/^[a-h][36]$/', $f[3]) ? self::sq($f[3]) : -1;
        $p->halfmove = (int) ($f[4] ?? 0);
        $p->fullmove = max(1, (int) ($f[5] ?? 1));
        if (count(array_keys($p->board, 'K')) !== 1 || count(array_keys($p->board, 'k')) !== 1) {
            throw new \InvalidArgumentException('Jede Seite braucht genau einen König.');
        }
        return $p;
    }

    public function fen(): string
    {
        return $this->key() . ' ' . $this->halfmove . ' ' . $this->fullmove;
    }

    /** Stellung für Stellungswiederholung (ohne Zugzähler). */
    public function key(): string
    {
        $rows = [];
        for ($r = 7; $r >= 0; $r--) {
            $s = '';
            $empty = 0;
            for ($f = 0; $f < 8; $f++) {
                $pc = $this->board[$r * 8 + $f];
                if ($pc === '') {
                    $empty++;
                    continue;
                }
                if ($empty) {
                    $s .= $empty;
                    $empty = 0;
                }
                $s .= $pc;
            }
            $rows[] = $s . ($empty ? $empty : '');
        }
        // En passant nur angeben, wenn das Schlagen auch möglich ist (wie bei Wiederholungen üblich)
        $ep = '-';
        if ($this->ep >= 0) {
            foreach ($this->legalMoves() as $m) {
                if (self::sq(substr($m, 2, 2)) === $this->ep && strtolower($this->board[self::sq(substr($m, 0, 2))]) === 'p') {
                    $ep = self::name($this->ep);
                    break;
                }
            }
        }
        return implode('/', $rows) . ' ' . $this->turn . ' ' . ($this->castling ?: '-') . ' ' . $ep;
    }

    public static function sq(string $name): int
    {
        return (ord($name[1]) - 49) * 8 + (ord($name[0]) - 97);
    }

    public static function name(int $sq): string
    {
        return chr(97 + $sq % 8) . chr(49 + intdiv($sq, 8));
    }

    private static function white(string $pc): bool
    {
        return $pc !== '' && ctype_upper($pc);
    }

    private function own(string $pc, string $color): bool
    {
        return $pc !== '' && (ctype_upper($pc) === ($color === 'w'));
    }

    /** Wird Feld $sq von $by ('w'/'b') angegriffen? */
    public function attacked(int $sq, string $by): bool
    {
        $f = $sq % 8;
        $r = intdiv($sq, 8);
        $up = $by === 'w';
        // Bauern
        $pr = $r + ($up ? -1 : 1);
        if ($pr >= 0 && $pr < 8) {
            foreach ([-1, 1] as $df) {
                $pf = $f + $df;
                if ($pf >= 0 && $pf < 8 && $this->board[$pr * 8 + $pf] === ($up ? 'P' : 'p')) {
                    return true;
                }
            }
        }
        foreach ([[self::KNIGHT, 'N'], [self::KING, 'K']] as [$offs, $type]) {
            foreach ($offs as [$df, $dr]) {
                $nf = $f + $df;
                $nr = $r + $dr;
                if ($nf >= 0 && $nf < 8 && $nr >= 0 && $nr < 8 && $this->board[$nr * 8 + $nf] === ($up ? $type : strtolower($type))) {
                    return true;
                }
            }
        }
        foreach ([[self::ROOK, 'R'], [self::BISHOP, 'B']] as [$dirs, $type]) {
            foreach ($dirs as [$df, $dr]) {
                $nf = $f + $df;
                $nr = $r + $dr;
                while ($nf >= 0 && $nf < 8 && $nr >= 0 && $nr < 8) {
                    $pc = $this->board[$nr * 8 + $nf];
                    if ($pc !== '') {
                        if (self::white($pc) === $up && (strtoupper($pc) === $type || strtoupper($pc) === 'Q')) {
                            return true;
                        }
                        break;
                    }
                    $nf += $df;
                    $nr += $dr;
                }
            }
        }
        return false;
    }

    public function inCheck(?string $color = null): bool
    {
        $color ??= $this->turn;
        $k = array_search($color === 'w' ? 'K' : 'k', $this->board, true);
        return $k !== false && $this->attacked((int) $k, $color === 'w' ? 'b' : 'w');
    }

    /** @return list<string> Pseudolegale Züge der Seite am Zug */
    private function pseudoMoves(): array
    {
        $c = $this->turn;
        $them = $c === 'w' ? 'b' : 'w';
        $out = [];
        foreach ($this->board as $from => $pc) {
            if (!$this->own($pc, $c)) {
                continue;
            }
            $f = $from % 8;
            $r = intdiv($from, 8);
            $type = strtoupper($pc);
            if ($type === 'P') {
                $dir = $c === 'w' ? 1 : -1;
                $startRank = $c === 'w' ? 1 : 6;
                $lastRank = $c === 'w' ? 7 : 0;
                $add = function (int $to) use (&$out, $from, $lastRank): void {
                    if (intdiv($to, 8) === $lastRank) {
                        foreach (['q', 'r', 'b', 'n'] as $pp) {
                            $out[] = self::name($from) . self::name($to) . $pp;
                        }
                    } else {
                        $out[] = self::name($from) . self::name($to);
                    }
                };
                $one = $from + 8 * $dir;
                if ($one >= 0 && $one < 64 && $this->board[$one] === '') {
                    $add($one);
                    $two = $from + 16 * $dir;
                    if ($r === $startRank && $this->board[$two] === '') {
                        $out[] = self::name($from) . self::name($two);
                    }
                }
                foreach ([-1, 1] as $df) {
                    $nf = $f + $df;
                    $nr = $r + $dir;
                    if ($nf < 0 || $nf > 7 || $nr < 0 || $nr > 7) {
                        continue;
                    }
                    $to = $nr * 8 + $nf;
                    if ($this->own($this->board[$to], $them) || $to === $this->ep) {
                        $add($to);
                    }
                }
                continue;
            }
            if ($type === 'N' || $type === 'K') {
                foreach ($type === 'N' ? self::KNIGHT : self::KING as [$df, $dr]) {
                    $nf = $f + $df;
                    $nr = $r + $dr;
                    if ($nf >= 0 && $nf < 8 && $nr >= 0 && $nr < 8 && !$this->own($this->board[$nr * 8 + $nf], $c)) {
                        $out[] = self::name($from) . self::name($nr * 8 + $nf);
                    }
                }
            } else {
                $dirs = match ($type) {
                    'R' => self::ROOK,
                    'B' => self::BISHOP,
                    default => [...self::ROOK, ...self::BISHOP],
                };
                foreach ($dirs as [$df, $dr]) {
                    $nf = $f + $df;
                    $nr = $r + $dr;
                    while ($nf >= 0 && $nf < 8 && $nr >= 0 && $nr < 8) {
                        $t = $this->board[$nr * 8 + $nf];
                        if ($this->own($t, $c)) {
                            break;
                        }
                        $out[] = self::name($from) . self::name($nr * 8 + $nf);
                        if ($t !== '') {
                            break;
                        }
                        $nf += $df;
                        $nr += $dr;
                    }
                }
            }
            // Rochade (nur Standardaufstellung: König e1/e8, Türme a/h)
            if ($type === 'K') {
                $home = $c === 'w' ? 4 : 60;
                if ($from === $home && !$this->attacked($home, $them)) {
                    $rk = $c === 'w' ? 'R' : 'r';
                    if (str_contains($this->castling, $c === 'w' ? 'K' : 'k') && $this->board[$home + 3] === $rk
                        && $this->board[$home + 1] === '' && $this->board[$home + 2] === ''
                        && !$this->attacked($home + 1, $them) && !$this->attacked($home + 2, $them)) {
                        $out[] = self::name($home) . self::name($home + 2);
                    }
                    if (str_contains($this->castling, $c === 'w' ? 'Q' : 'q') && $this->board[$home - 4] === $rk
                        && $this->board[$home - 1] === '' && $this->board[$home - 2] === '' && $this->board[$home - 3] === ''
                        && !$this->attacked($home - 1, $them) && !$this->attacked($home - 2, $them)) {
                        $out[] = self::name($home) . self::name($home - 2);
                    }
                }
            }
        }
        return $out;
    }

    /** @return list<string> */
    public function legalMoves(): array
    {
        $out = [];
        foreach ($this->pseudoMoves() as $m) {
            $copy = clone $this;
            $copy->apply($m);
            if (!$copy->inCheck($this->turn)) {
                $out[] = $m;
            }
        }
        return $out;
    }

    /** Führt einen Zug aus, wenn er legal ist (Rochade auch als e1h1 akzeptiert). */
    public function play(string $uci): bool
    {
        $uci = strtolower(trim($uci));
        if (!preg_match('/^[a-h][1-8][a-h][1-8][qrbn]?$/', $uci)) {
            return false;
        }
        $legal = $this->legalMoves();
        if (!in_array($uci, $legal, true)) {
            // Rochade als „König schlägt Turm“
            $alt = ['e1h1' => 'e1g1', 'e1a1' => 'e1c1', 'e8h8' => 'e8g8', 'e8a8' => 'e8c8'][$uci] ?? null;
            if ($alt === null || !in_array($alt, $legal, true) || strtolower($this->board[self::sq(substr($uci, 0, 2))]) !== 'k') {
                return false;
            }
            $uci = $alt;
        }
        $this->apply($uci);
        return true;
    }

    /** Zug ohne Prüfung ausführen. */
    private function apply(string $uci): void
    {
        $from = self::sq(substr($uci, 0, 2));
        $to = self::sq(substr($uci, 2, 2));
        $pc = $this->board[$from];
        $c = $this->turn;
        $type = strtoupper($pc);
        $capture = $this->board[$to] !== '';
        if ($type === 'P' && $to === $this->ep && !$capture) {
            $this->board[$to + ($c === 'w' ? -8 : 8)] = '';
            $capture = true;
        }
        $this->board[$to] = $pc;
        $this->board[$from] = '';
        if (strlen($uci) === 5) {
            $this->board[$to] = $c === 'w' ? strtoupper($uci[4]) : $uci[4];
        }
        if ($type === 'K' && abs($to - $from) === 2) {
            $rookFrom = $to > $from ? $from + 3 : $from - 4;
            $rookTo = $to > $from ? $from + 1 : $from - 1;
            $this->board[$rookTo] = $this->board[$rookFrom];
            $this->board[$rookFrom] = '';
        }
        // Rochaderechte
        $lose = [4 => 'KQ', 60 => 'kq', 0 => 'Q', 7 => 'K', 56 => 'q', 63 => 'k'];
        foreach ([$from, $to] as $s) {
            if (isset($lose[$s])) {
                $this->castling = str_replace(str_split($lose[$s]), '', $this->castling);
            }
        }
        $this->ep = $type === 'P' && abs($to - $from) === 16 ? ($from + $to) >> 1 : -1;
        $this->halfmove = $type === 'P' || $capture ? 0 : $this->halfmove + 1;
        if ($c === 'b') {
            $this->fullmove++;
        }
        $this->turn = $c === 'w' ? 'b' : 'w';
    }

    /** Hat $color noch genug Material, um theoretisch matt zu setzen? */
    public function canMate(string $color): bool
    {
        $minor = 0;
        foreach ($this->board as $pc) {
            if (!$this->own($pc, $color)) {
                continue;
            }
            $t = strtoupper($pc);
            if ($t === 'P' || $t === 'R' || $t === 'Q') {
                return true;
            }
            if ($t === 'N' || $t === 'B') {
                $minor++;
            }
        }
        return $minor >= 2;
    }

    /** Keine Seite kann mehr matt setzen (K–K, K+Leichtfigur–K, nur gleichfarbige Läufer). */
    public function insufficient(): bool
    {
        $bishops = [];
        $knights = 0;
        foreach ($this->board as $sq => $pc) {
            $t = strtoupper($pc);
            if ($t === 'P' || $t === 'R' || $t === 'Q') {
                return false;
            }
            if ($t === 'N') {
                $knights++;
            }
            if ($t === 'B') {
                $bishops[] = ($sq % 8 + intdiv($sq, 8)) % 2;
            }
        }
        if ($knights === 0) {
            return count(array_unique($bishops)) <= 1;
        }
        return $knights === 1 && !$bishops;
    }

    /**
     * Partie aus Startstellung und Zügen. Liefert das Ende oder null.
     * @param list<string> $moves
     * @return array{pos:self,ende:?array{ergebnis:string,grund:string}}
     */
    public static function replay(string $startFen, array $moves): array
    {
        $pos = self::fromFen($startFen);
        $seen = [$pos->key() => 1];
        $ende = null;
        foreach ($moves as $i => $m) {
            if ($ende !== null || !$pos->play($m)) {
                throw new \InvalidArgumentException('Ungültiger Zug ' . ($i + 1) . ': ' . $m);
            }
            $k = $pos->key();
            $seen[$k] = ($seen[$k] ?? 0) + 1;
            $ende = $pos->ende($seen[$k]);
        }
        return ['pos' => $pos, 'ende' => $ende];
    }

    /** @return array{ergebnis:string,grund:string}|null */
    public function ende(int $repetitions = 1): ?array
    {
        if (!$this->legalMoves()) {
            return $this->inCheck()
                ? ['ergebnis' => $this->turn === 'w' ? '0-1' : '1-0', 'grund' => 'matt']
                : ['ergebnis' => '1/2-1/2', 'grund' => 'patt'];
        }
        if ($this->insufficient()) {
            return ['ergebnis' => '1/2-1/2', 'grund' => 'material'];
        }
        if ($repetitions >= 3) {
            return ['ergebnis' => '1/2-1/2', 'grund' => 'wiederholung'];
        }
        if ($this->halfmove >= 100) {
            return ['ergebnis' => '1/2-1/2', 'grund' => '50zuege'];
        }
        return null;
    }

    /** Für Tests: Anzahl Blattknoten bis Tiefe $depth. */
    public function perft(int $depth): int
    {
        if ($depth === 0) {
            return 1;
        }
        $moves = $this->legalMoves();
        if ($depth === 1) {
            return count($moves);
        }
        $n = 0;
        foreach ($moves as $m) {
            $c = clone $this;
            $c->apply($m);
            $n += $c->perft($depth - 1);
        }
        return $n;
    }
}
