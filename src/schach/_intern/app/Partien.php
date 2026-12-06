<?php
declare(strict_types=1);

namespace Schach;

defined('SCHACH') || exit;

/** Gespeicherte Partien und Analysebretter (Tabelle partie). */
final class Partien
{
    /** sammlung = ganze PGN-Datei (z. B. ein Turnier); zuege enthält dann die Anzahl der Partien. */
    /** mensch = Mensch gegen Mensch (am Gerät oder online) */
    public const ARTEN = ['spiel', 'analyse', 'import', 'sammlung', 'mensch'];
    public const ERGEBNISSE = ['1-0', '0-1', '1/2-1/2', '*'];
    public const MAX_PGN = 2 * 1024 * 1024;
    public const MAX_SAMMLUNG = 12 * 1024 * 1024;
    public const MAX_STAND = 65535;
    public const SEITE = 50;
    private const LISTE = 'id, art, titel, weiss, schwarz, ergebnis, eco, eroeffnung, datum, zuege, laufend, erstellt, geaendert';

    public function __construct(private readonly \PDO $db)
    {
    }

    /**
     * @param array{q?:string,art?:string,ergebnis?:string,laufend?:bool,seite?:int} $f
     * @return array{partien:list<array<string,mixed>>,gesamt:int,seite:int,proSeite:int}
     */
    public function liste(array $f): array
    {
        [$sqlWhere, $args] = self::filter($f);
        $st = $this->db->prepare('SELECT COUNT(*) FROM partie' . $sqlWhere);
        $st->execute($args);
        $total = (int) $st->fetchColumn();
        $page = max(0, (int) ($f['seite'] ?? 0));
        $st = $this->db->prepare('SELECT ' . self::LISTE . ' FROM partie' . $sqlWhere
            . ' ORDER BY geaendert DESC, id DESC LIMIT ' . self::SEITE . ' OFFSET ' . ($page * self::SEITE));
        $st->execute($args);
        $rows = array_map([self::class, 'typed'], $st->fetchAll(\PDO::FETCH_ASSOC));
        return ['partien' => $rows, 'gesamt' => $total, 'seite' => $page, 'proSeite' => self::SEITE];
    }

    /** Löscht alle Partien, die zum Filter passen (wie in der Liste). */
    public function loeschenFilter(array $f): int
    {
        [$sqlWhere, $args] = self::filter($f);
        $st = $this->db->prepare('DELETE FROM partie' . $sqlWhere);
        $st->execute($args);
        return $st->rowCount();
    }

    /** @return array{0:string,1:list<mixed>} */
    private static function filter(array $f): array
    {
        $where = [];
        $args = [];
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            foreach (preg_split('/\s+/', mb_substr($q, 0, 100)) ?: [] as $word) {
                $like = '%' . addcslashes($word, '%_\\') . '%';
                $where[] = '(titel LIKE ? OR weiss LIKE ? OR schwarz LIKE ? OR eroeffnung LIKE ? OR eco LIKE ?)';
                array_push($args, $like, $like, $like, $like, $like);
            }
        }
        if (in_array($f['art'] ?? '', self::ARTEN, true)) {
            $where[] = 'art = ?';
            $args[] = $f['art'];
        }
        if (in_array($f['ergebnis'] ?? '', self::ERGEBNISSE, true)) {
            $where[] = 'ergebnis = ?';
            $args[] = $f['ergebnis'];
        }
        if (!empty($f['laufend'])) {
            $where[] = 'laufend = 1';
        }
        return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $args];
    }

    /** @return array<string,mixed>|null */
    public function laden(int $id): ?array
    {
        $st = $this->db->prepare('SELECT ' . self::LISTE . ', pgn, stand FROM partie WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $row = self::typed($row);
        $row['stand'] = $row['stand'] !== null ? json_decode((string) $row['stand'], true) : null;
        return $row;
    }

    /**
     * Legt eine Partie an oder überschreibt sie (mit id).
     * @param array<string,mixed> $d
     */
    public function speichern(array $d): int
    {
        $v = self::clean($d);
        $id = (int) ($d['id'] ?? 0);
        if ($id > 0) {
            $st = $this->db->prepare('UPDATE partie SET art = ?, titel = ?, weiss = ?, schwarz = ?, ergebnis = ?, eco = ?,
                eroeffnung = ?, datum = ?, zuege = ?, laufend = ?, pgn = ?, stand = ?, geaendert = NOW() WHERE id = ?');
            $st->execute([...array_values($v), $id]);
            if ($st->rowCount() === 0 && !$this->exists($id)) {
                throw new \RuntimeException('Die Partie gibt es nicht mehr. Bitte mit „Speichern unter“ neu anlegen.');
            }
            return $id;
        }
        $this->db->prepare('INSERT INTO partie (art, titel, weiss, schwarz, ergebnis, eco, eroeffnung, datum, zuege, laufend, pgn, stand, erstellt, geaendert)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())')->execute(array_values($v));
        return (int) $this->db->lastInsertId();
    }

    /**
     * Viele Partien auf einmal (PGN-Import).
     * @param list<array<string,mixed>> $list
     */
    public function importieren(array $list): int
    {
        $this->db->beginTransaction();
        try {
            $n = 0;
            foreach ($list as $d) {
                if (is_array($d)) {
                    unset($d['id']);
                    $d['art'] = 'import';
                    $d['laufend'] = false;
                    $d['stand'] = null;
                    $this->speichern($d);
                    $n++;
                }
            }
            $this->db->commit();
            return $n;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function umbenennen(int $id, string $titel): void
    {
        $this->db->prepare('UPDATE partie SET titel = ?, geaendert = NOW() WHERE id = ?')
            ->execute([mb_substr(trim($titel), 0, 200), $id]);
    }

    /** @param list<int> $ids */
    public function loeschen(array $ids): int
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn(int $i) => $i > 0));
        if (!$ids) {
            return 0;
        }
        $st = $this->db->prepare('DELETE FROM partie WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
        $st->execute($ids);
        return $st->rowCount();
    }

    /**
     * PGN aller (oder der gewählten) Partien, durch Leerzeilen getrennt.
     * @param list<int> $ids leer = alle
     * @return iterable<string>
     */
    public function export(array $ids): iterable
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn(int $i) => $i > 0));
        $sql = 'SELECT pgn FROM partie' . ($ids ? ' WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')' : '')
            . ' ORDER BY erstellt, id';
        $st = $this->db->prepare($sql);
        $st->execute($ids);
        while (($pgn = $st->fetchColumn()) !== false) {
            yield rtrim((string) $pgn) . "\n\n";
        }
    }

    private function exists(int $id): bool
    {
        $st = $this->db->prepare('SELECT 1 FROM partie WHERE id = ?');
        $st->execute([$id]);
        return (bool) $st->fetchColumn();
    }

    /**
     * Prüft und kürzt die Felder in der Reihenfolge der SQL-Platzhalter.
     * @param array<string,mixed> $d
     * @return array<string,mixed>
     */
    private static function clean(array $d): array
    {
        $str = static fn(string $k, int $max): string => mb_substr(trim(is_scalar($d[$k] ?? null) ? (string) $d[$k] : ''), 0, $max);
        $art = (string) ($d['art'] ?? '');
        if (!in_array($art, self::ARTEN, true)) {
            throw new \InvalidArgumentException('Unbekannte Art.');
        }
        $pgn = is_string($d['pgn'] ?? null) ? $d['pgn'] : '';
        if (trim($pgn) === '') {
            throw new \InvalidArgumentException('Die Partie ist leer.');
        }
        $max = $art === 'sammlung' ? self::MAX_SAMMLUNG : self::MAX_PGN;
        if (strlen($pgn) > $max || !mb_check_encoding($pgn, 'UTF-8')) {
            throw new \InvalidArgumentException('Die PGN ist zu groß (höchstens ' . ($max >> 20) . ' MB) oder kein gültiger Text.');
        }
        $stand = null;
        if (isset($d['stand']) && $d['stand'] !== null) {
            $stand = json_encode($d['stand'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($stand === false || strlen($stand) > self::MAX_STAND) {
                throw new \InvalidArgumentException('Der Spielstand ist ungültig.');
            }
        }
        $ergebnis = (string) ($d['ergebnis'] ?? '*');
        $datum = (string) ($d['datum'] ?? '');
        $eco = strtoupper($str('eco', 3));
        return [
            'art' => $art,
            'titel' => $str('titel', 200),
            'weiss' => $str('weiss', 100),
            'schwarz' => $str('schwarz', 100),
            'ergebnis' => in_array($ergebnis, self::ERGEBNISSE, true) ? $ergebnis : '*',
            'eco' => preg_match('/^[A-E]\d\d$/', $eco) ? $eco : '',
            'eroeffnung' => $str('eroeffnung', 200),
            'datum' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum) && checkdate((int) substr($datum, 5, 2), (int) substr($datum, 8, 2), (int) substr($datum, 0, 4)) ? $datum : null,
            'zuege' => max(0, min(65535, (int) ($d['zuege'] ?? 0))),
            'laufend' => !empty($d['laufend']) && ($art === 'spiel' || $art === 'mensch') ? 1 : 0,
            'pgn' => $pgn,
            'stand' => $stand,
        ];
    }

    /** @param array<string,mixed> $r */
    private static function typed(array $r): array
    {
        $r['id'] = (int) $r['id'];
        $r['zuege'] = (int) $r['zuege'];
        $r['laufend'] = (bool) $r['laufend'];
        return $r;
    }
}
