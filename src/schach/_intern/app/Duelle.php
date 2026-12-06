<?php
declare(strict_types=1);

namespace Schach;

defined('SCHACH') || exit;

/**
 * Online-Partien Mensch gegen Mensch (Tabelle duell).
 * Der Betreiber spielt angemeldet, der Gast nur über den geheimen Link (token).
 * Der Server prüft jeden Zug (Regeln) und führt die Uhr.
 *
 * Uhr: Sie läuft für die Seite am Zug, sobald beide Seiten ihren ersten Zug gemacht haben.
 * Fernschach: statt Uhr eine Frist von „tage“ Tagen pro Zug (ebenfalls ab dem zweiten Halbzug).
 */
final class Duelle
{
    public const MODI = ['ohne', 'uhr', 'fern'];
    public const TAGE = [1, 2, 3, 5, 7, 14];
    private const NAMEN = ['matt' => 'Schachmatt', 'patt' => 'Patt', 'material' => 'ungenügendes Material',
        'wiederholung' => 'dreifache Stellungswiederholung', '50zuege' => '50-Züge-Regel', 'zeit' => 'Zeitüberschreitung',
        'frist' => 'Fristüberschreitung', 'aufgabe' => 'Aufgabe', 'remis' => 'Remis vereinbart', 'abgebrochen' => 'abgebrochen'];

    public function __construct(private readonly \PDO $db)
    {
    }

    public static function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    public static function grundText(string $g): string
    {
        return self::NAMEN[$g] ?? $g;
    }

    public static function hostName(): string
    {
        return (string) Config::get('spielername', '') ?: 'Gastgeber';
    }

    // ---------- Anlegen und Lesen ----------

    /** @param array<string,mixed> $d */
    public function erstellen(array $d): array
    {
        $farbe = (string) ($d['farbe'] ?? 'w');
        if ($farbe === 'zufall') {
            $farbe = random_int(0, 1) ? 'w' : 'b';
        }
        if (!in_array($farbe, ['w', 'b'], true)) {
            throw new \InvalidArgumentException('Ungültige Farbe.');
        }
        $modus = (string) ($d['modus'] ?? 'ohne');
        if (!in_array($modus, self::MODI, true)) {
            throw new \InvalidArgumentException('Ungültige Bedenkzeit.');
        }
        $min = $modus === 'uhr' ? max(1, min(180, (int) ($d['minuten'] ?? 10))) : 0;
        $inc = $modus === 'uhr' ? max(0, min(180, (int) ($d['inkrement'] ?? 0))) : 0;
        $tage = $modus === 'fern' ? (int) ($d['tage'] ?? 3) : 0;
        if ($modus === 'fern' && !in_array($tage, self::TAGE, true)) {
            throw new \InvalidArgumentException('Ungültige Frist.');
        }
        $token = bin2hex(random_bytes(16));
        $this->db->prepare('INSERT INTO duell (token, host_farbe, gast_name, start_fen, zuege, modus, minuten, inkrement, tage,
                uhr_w, uhr_b, zug_zeit, erstellt, geaendert) VALUES (?, ?, ?, ?, \'\', ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())')
            ->execute([$token, $farbe, '', Regeln::START, $modus, $min, $inc, $tage, $min * 60000, $min * 60000, self::nowMs()]);
        return $this->byId((int) $this->db->lastInsertId());
    }

    public function byId(int $id): array
    {
        $st = $this->db->prepare('SELECT * FROM duell WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$row) {
            throw new \RuntimeException('Diese Partie gibt es nicht.');
        }
        return $row;
    }

    /**
     * Führt eine Änderung unter Zeilensperre aus (gleichzeitige Züge beider Seiten).
     * @param callable(array):array $fn
     */
    public function atomar(int $id, callable $fn): array
    {
        $this->db->beginTransaction();
        try {
            $st = $this->db->prepare('SELECT * FROM duell WHERE id = ? FOR UPDATE');
            $st->execute([$id]);
            $row = $st->fetch(\PDO::FETCH_ASSOC);
            if (!$row) {
                throw new \RuntimeException('Diese Partie gibt es nicht.');
            }
            $r = $fn($row);
            $this->db->commit();
            return $r;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function byToken(string $token): ?array
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $token)) {
            return null;
        }
        $st = $this->db->prepare('SELECT * FROM duell WHERE token = ?');
        $st->execute([$token]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** @return list<array<string,mixed>> Für die Übersicht des Betreibers */
    public function liste(): array
    {
        $rows = $this->db->query("SELECT * FROM duell ORDER BY status = 'laeuft' DESC, geaendert DESC LIMIT 200")->fetchAll(\PDO::FETCH_ASSOC);
        return array_map(fn(array $r) => $this->ansicht($this->pruefeZeit($r), 'host'), $rows);
    }

    // ---------- Ansicht ----------

    /** @return list<string> */
    private static function zuege(array $r): array
    {
        return $r['zuege'] === '' ? [] : explode(' ', (string) $r['zuege']);
    }

    /** Farbe am Zug. */
    private static function amZug(array $r): string
    {
        $first = explode(' ', (string) $r['start_fen'])[1] ?? 'w';
        $n = count(self::zuege($r));
        return ($n % 2 === 0) === ($first === 'w') ? 'w' : 'b';
    }

    /** Läuft Uhr bzw. Frist schon? (ab dem zweiten Halbzug) */
    private static function zeitLaeuft(array $r): bool
    {
        return $r['status'] === 'laeuft' && $r['modus'] !== 'ohne' && count(self::zuege($r)) >= 2;
    }

    /**
     * Öffentliche Sicht auf eine Partie.
     * @param 'host'|'gast' $wer
     */
    public function ansicht(array $r, string $wer): array
    {
        $now = self::nowMs();
        $turn = self::amZug($r);
        $uhrW = (int) $r['uhr_w'];
        $uhrB = (int) $r['uhr_b'];
        $laeuft = self::zeitLaeuft($r) && $r['modus'] === 'uhr' ? $turn : null;
        if ($laeuft) {
            $el = $now - (int) $r['zug_zeit'];
            if ($laeuft === 'w') {
                $uhrW = max(0, $uhrW - $el);
            } else {
                $uhrB = max(0, $uhrB - $el);
            }
        }
        $meine = $wer === 'host' ? $r['host_farbe'] : ($r['host_farbe'] === 'w' ? 'b' : 'w');
        $hostName = self::hostName();
        $gastName = (string) $r['gast_name'];
        $v = [
            'id' => $wer === 'host' ? (int) $r['id'] : null,
            'meineFarbe' => $meine,
            'weiss' => $r['host_farbe'] === 'w' ? $hostName : ($gastName ?: 'Gast'),
            'schwarz' => $r['host_farbe'] === 'b' ? $hostName : ($gastName ?: 'Gast'),
            'gastBeigetreten' => $gastName !== '',
            'startFen' => (string) $r['start_fen'],
            'zuege' => self::zuege($r),
            'amZug' => $turn,
            'status' => (string) $r['status'],
            'ergebnis' => (string) $r['ergebnis'],
            'grund' => (string) $r['grund'],
            'grundText' => self::grundText((string) $r['grund']),
            'modus' => (string) $r['modus'],
            'minuten' => (int) $r['minuten'],
            'inkrement' => (int) $r['inkrement'],
            'tage' => (int) $r['tage'],
            'uhrWeiss' => $uhrW,
            'uhrSchwarz' => $uhrB,
            'uhrLaeuft' => $laeuft,
            'frist' => self::zeitLaeuft($r) && $r['modus'] === 'fern' ? (int) $r['zug_zeit'] + (int) $r['tage'] * 86400000 : null,
            'remis' => (string) $r['remis'],
            'version' => (int) $r['version'],
            'serverZeit' => $now,
            'geaendert' => (string) $r['geaendert'],
        ];
        if ($wer === 'host') {
            $v['link'] = Mailer::baseUrl() . '?spiel=' . $r['token'];
            $v['gastEmail'] = (string) $r['gast_email'] !== '';
            $v['partieId'] = $r['partie_id'] !== null ? (int) $r['partie_id'] : null;
        }
        return $v;
    }

    // ---------- Zeit ----------

    /** Beendet die Partie, wenn Uhr oder Frist der Seite am Zug abgelaufen ist. */
    public function pruefeZeit(array $r): array
    {
        if (!self::zeitLaeuft($r)) {
            return $r;
        }
        $turn = self::amZug($r);
        $el = self::nowMs() - (int) $r['zug_zeit'];
        $over = $r['modus'] === 'uhr'
            ? (int) $r['uhr_' . $turn] - $el <= 0
            : $el > (int) $r['tage'] * 86400000;
        if (!$over) {
            return $r;
        }
        if ($r['modus'] === 'uhr') {
            $r['uhr_' . $turn] = 0;
        }
        $pos = Regeln::replay((string) $r['start_fen'], self::zuege($r))['pos'];
        $other = $turn === 'w' ? 'b' : 'w';
        $ergebnis = $pos->canMate($other) ? ($turn === 'w' ? '0-1' : '1-0') : '1/2-1/2';
        return $this->beenden($r, $ergebnis, $r['modus'] === 'uhr' ? 'zeit' : 'frist');
    }

    // ---------- Aktionen ----------

    /** @param 'w'|'b' $farbe */
    public function ziehen(array $r, string $farbe, string $uci, ?int $ply = null): array
    {
        $r = $this->pruefeZeit($r);
        if ($r['status'] !== 'laeuft') {
            throw new \RuntimeException('Die Partie ist beendet.');
        }
        $moves = self::zuege($r);
        if ($ply !== null && $ply !== count($moves)) {
            throw new \RuntimeException('Die Stellung hat sich inzwischen geändert. Bitte neu laden.');
        }
        if (self::amZug($r) !== $farbe) {
            throw new \RuntimeException('Du bist nicht am Zug.');
        }
        try {
            $res = Regeln::replay((string) $r['start_fen'], [...$moves, $uci]);
        } catch (\InvalidArgumentException) {
            throw new \RuntimeException('Dieser Zug ist nicht erlaubt.');
        }
        $now = self::nowMs();
        if (self::zeitLaeuft($r) && $r['modus'] === 'uhr') {
            $left = (int) $r['uhr_' . $farbe] - ($now - (int) $r['zug_zeit']);
            $r['uhr_' . $farbe] = $left + (int) $r['inkrement'] * 1000;
        }
        // Zug in Standardschreibweise ablegen (Rochade e1g1)
        $moves[] = self::normalize((string) $r['start_fen'], $moves, $uci);
        $remis = $r['remis'] === $farbe ? $farbe : ''; // eigenes Angebot bleibt, fremdes gilt als abgelehnt
        $this->db->prepare('UPDATE duell SET zuege = ?, uhr_w = ?, uhr_b = ?, zug_zeit = ?, remis = ?, version = version + 1, geaendert = NOW() WHERE id = ?')
            ->execute([implode(' ', $moves), $r['uhr_w'], $r['uhr_b'], $now, $remis, $r['id']]);
        $r = $this->byId((int) $r['id']);
        if ($res['ende']) {
            $r = $this->beenden($r, $res['ende']['ergebnis'], $res['ende']['grund']);
        } else {
            $this->benachrichtigeZug($r, $farbe);
        }
        return $r;
    }

    private static function normalize(string $start, array $moves, string $uci): string
    {
        $uci = strtolower($uci);
        $alt = ['e1h1' => 'e1g1', 'e1a1' => 'e1c1', 'e8h8' => 'e8g8', 'e8a8' => 'e8c8'][$uci] ?? null;
        if ($alt !== null) {
            $pos = Regeln::replay($start, $moves)['pos'];
            if (strtolower($pos->board[Regeln::sq(substr($uci, 0, 2))]) === 'k') {
                return $alt;
            }
        }
        return $uci;
    }

    public function aufgeben(array $r, string $farbe): array
    {
        $r = $this->pruefeZeit($r);
        if ($r['status'] !== 'laeuft') {
            throw new \RuntimeException('Die Partie ist beendet.');
        }
        return $this->beenden($r, $farbe === 'w' ? '0-1' : '1-0', 'aufgabe');
    }

    /** @param 'anbieten'|'annehmen'|'ablehnen' $was */
    public function remis(array $r, string $farbe, string $was): array
    {
        $r = $this->pruefeZeit($r);
        if ($r['status'] !== 'laeuft') {
            throw new \RuntimeException('Die Partie ist beendet.');
        }
        if (!in_array($was, ['anbieten', 'annehmen', 'ablehnen'], true)) {
            throw new \InvalidArgumentException('Unbekannte Aktion.');
        }
        $other = $farbe === 'w' ? 'b' : 'w';
        if ($was === 'annehmen') {
            if ($r['remis'] !== $other) {
                throw new \RuntimeException('Es liegt kein Remisangebot vor.');
            }
            return $this->beenden($r, '1/2-1/2', 'remis');
        }
        $neu = $was === 'anbieten' ? $farbe : ($r['remis'] === $other ? '' : (string) $r['remis']);
        if ($was === 'anbieten' && $r['remis'] === $other) {
            return $this->beenden($r, '1/2-1/2', 'remis'); // beide wollen Remis
        }
        $this->db->prepare('UPDATE duell SET remis = ?, version = version + 1, geaendert = NOW() WHERE id = ?')->execute([$neu, $r['id']]);
        return $this->byId((int) $r['id']);
    }

    public function beitreten(array $r, string $name, string $email): array
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        if ($name === '' || mb_strlen($name) > 60) {
            throw new \InvalidArgumentException('Bitte einen Namen mit höchstens 60 Zeichen angeben.');
        }
        $email = trim($email);
        if ($email !== '' && !Mailer::valid($email)) {
            throw new \InvalidArgumentException('Die E-Mail-Adresse ist ungültig.');
        }
        $first = (string) $r['gast_name'] === '';
        $this->db->prepare('UPDATE duell SET gast_name = ?, gast_email = ?, version = version + 1, geaendert = NOW() WHERE id = ?')
            ->execute([$name, $email, $r['id']]);
        $r = $this->byId((int) $r['id']);
        if ($first) {
            $this->mailHost($r, "$name hat deine Einladung angenommen", "$name spielt jetzt mit dir.");
        }
        return $r;
    }

    public function abbrechen(array $r): array
    {
        if ($r['status'] !== 'laeuft') {
            throw new \RuntimeException('Die Partie ist schon beendet.');
        }
        return $this->beenden($r, '*', 'abgebrochen');
    }

    public function loeschen(int $id): void
    {
        $this->db->prepare('DELETE FROM duell WHERE id = ?')->execute([$id]);
    }

    public function verknuepfen(int $id, int $partieId): void
    {
        $this->db->prepare('UPDATE duell SET partie_id = ? WHERE id = ?')->execute([$partieId, $id]);
    }

    private function beenden(array $r, string $ergebnis, string $grund): array
    {
        $this->db->prepare("UPDATE duell SET status = 'beendet', ergebnis = ?, grund = ?, remis = '', uhr_w = ?, uhr_b = ?,
            version = version + 1, geaendert = NOW() WHERE id = ? AND status = 'laeuft'")
            ->execute([$ergebnis, $grund, $r['uhr_w'], $r['uhr_b'], $r['id']]);
        $r = $this->byId((int) $r['id']);
        $text = 'Ergebnis: ' . str_replace('1/2-1/2', '½–½', $ergebnis) . ' (' . self::grundText($grund) . ').';
        $this->mailHost($r, 'Partie gegen ' . ($r['gast_name'] ?: 'Gast') . ' beendet', $text);
        $this->mailGast($r, 'Partie gegen ' . self::hostName() . ' beendet', $text);
        return $r;
    }

    // ---------- E-Mails (nur Fernschach) ----------

    private function benachrichtigeZug(array $r, string $wer): void
    {
        if ($r['modus'] !== 'fern') {
            return;
        }
        $n = count(self::zuege($r));
        $frist = (int) $r['tage'] . ' ' . ((int) $r['tage'] === 1 ? 'Tag' : 'Tage');
        if ($wer === $r['host_farbe']) {
            $this->mailGast($r, self::hostName() . ' hat gezogen', "Du bist am Zug (Halbzug $n). Du hast $frist Zeit.");
        } else {
            $this->mailHost($r, ($r['gast_name'] ?: 'Gast') . ' hat gezogen', "Du bist am Zug (Halbzug $n). Du hast $frist Zeit.");
        }
    }

    private function mailHost(array $r, string $subject, string $text): void
    {
        $to = (string) Config::get('mail_an', '');
        if ($r['modus'] === 'fern' && Mailer::valid($to)) {
            Mailer::send($to, $subject, $text . "\n\nZur Partie: " . Mailer::baseUrl() . '#/mensch');
        }
    }

    private function mailGast(array $r, string $subject, string $text): void
    {
        if ($r['modus'] === 'fern' && Mailer::valid((string) $r['gast_email'])) {
            Mailer::send((string) $r['gast_email'], $subject, $text . "\n\nZur Partie: " . Mailer::baseUrl() . '?spiel=' . $r['token']);
        }
    }
}
