<?php
declare(strict_types=1);

namespace Schach;

use PDO;

defined('SCHACH') || exit;

/**
 * Importiert ein Datenpaket (Eröffnungsdatenbank) stückweise in eine Schattentabelle
 * und tauscht sie am Ende in einem Schritt gegen die aktive Tabelle aus.
 * So bleibt die Seite während des Imports nutzbar, und ein Abbruch schadet nicht.
 */
final class DataImport
{
    public const TABLE = 'explorer_move';
    private const NEW = 'explorer_move_new';
    private const OLD = 'explorer_move_old';
    private const STATE = 'explorer_import';
    public const INFO = 'explorer_data';
    private const BATCH = 1000;

    public function __construct(private PDO $db)
    {
    }

    public static function setting(PDO $db, string $k): ?array
    {
        $st = $db->prepare('SELECT v FROM settings WHERE k = ?');
        $st->execute([$k]);
        $v = $st->fetchColumn();
        $a = is_string($v) ? json_decode($v, true) : null;
        return is_array($a) ? $a : null;
    }

    private function save(string $k, ?array $v): void
    {
        if ($v === null) {
            $this->db->prepare('DELETE FROM settings WHERE k = ?')->execute([$k]);
            return;
        }
        $this->db->prepare('REPLACE INTO settings (k, v) VALUES (?, ?)')
            ->execute([$k, json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    }

    /** Laufender Import oder null. */
    public function state(): ?array
    {
        return self::setting($this->db, self::STATE);
    }

    /** Aktuell eingespielter Datenstand oder null. */
    public function info(): ?array
    {
        return self::setting($this->db, self::INFO);
    }

    public function start(string $file): array
    {
        if (!Db::tableExists($this->db, self::TABLE)) {
            throw new \RuntimeException('Die Tabelle für die Eröffnungsdatenbank fehlt. Bitte zuerst Update 0.4.0 einspielen.');
        }
        $pkg = Package::open($file);
        if (!$pkg->isData() || !$pkg->validate(Version::current())) {
            throw new \RuntimeException(implode(' ', $pkg->errors) ?: 'Kein gültiges Datenpaket.');
        }
        $this->db->exec('DROP TABLE IF EXISTS ' . self::NEW);
        $this->db->exec('CREATE TABLE ' . self::NEW . ' LIKE ' . self::TABLE);
        $state = [
            'file' => basename($file),
            'sha256' => $pkg->sha256,
            'version' => (string) $pkg->manifest['version'],
            'sources' => $pkg->manifest['sources'] ?? new \stdClass(),
            'chunks' => count($pkg->chunks()),
            'rows_total' => (int) ($pkg->manifest['rows'] ?? 0),
            'next' => 0,
            'rows' => 0,
            'started_at' => date('Y-m-d H:i:s'),
        ];
        $this->save(self::STATE, $state);
        Log::write('daten', 'start', "Import Eröffnungsdaten {$state['version']} aus {$state['file']} begonnen");
        return $state;
    }

    /**
     * Importiert Blöcke, bis etwa $seconds Sekunden vergangen sind.
     * Gibt den neuen Zustand zurück; 'next' === 'chunks' heißt: bereit zum Abschluss.
     */
    public function step(float $seconds = 8.0): array
    {
        $state = $this->state() ?? throw new \RuntimeException('Es läuft kein Import.');
        $path = Updater::updatesDir() . '/' . $state['file'];
        if (!is_file($path) || !hash_equals((string) $state['sha256'], (string) hash_file('sha256', $path))) {
            throw new \RuntimeException('Das Datenpaket wurde während des Imports verändert oder gelöscht. Bitte neu starten.');
        }
        @set_time_limit(120);
        $pkg = Package::open($path);
        $t0 = microtime(true);
        while ($state['next'] < $state['chunks'] && microtime(true) - $t0 < $seconds) {
            $state['rows'] += $this->importChunk($pkg->readChunk((int) $state['next']));
            $state['next']++;
            $this->save(self::STATE, $state);
        }
        return $state;
    }

    private function importChunk(string $data): int
    {
        $rows = [];
        $count = 0;
        $this->db->beginTransaction();
        try {
            foreach (explode("\n", $data) as $line) {
                if ($line === '') {
                    continue;
                }
                $f = explode("\t", $line);
                if (count($f) !== 7 || !preg_match('/^[a-h][1-8][a-h][1-8][qrbn]?$/', $f[2])) {
                    throw new \RuntimeException('Ungültige Datenzeile: ' . substr($line, 0, 80));
                }
                $rows[] = $f;
                if (count($rows) >= self::BATCH) {
                    $count += $this->insert($rows);
                    $rows = [];
                }
            }
            if ($rows) {
                $count += $this->insert($rows);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return $count;
    }

    /** @param list<list<string>> $rows */
    private function insert(array $rows): int
    {
        static $stmts = [];
        $n = count($rows);
        $st = $stmts[$n] ??= $this->db->prepare('INSERT INTO ' . self::NEW
            . ' (source, pos_key, move, white, draws, black, avg_elo) VALUES '
            . implode(',', array_fill(0, $n, '(?,?,?,?,?,?,?)')));
        $params = [];
        foreach ($rows as $f) {
            array_push($params, (int) $f[0], (int) $f[1], $f[2], (int) $f[3], (int) $f[4], (int) $f[5], min(65535, (int) $f[6]));
        }
        $st->execute($params);
        return $n;
    }

    /** Tauscht die fertige Schattentabelle gegen die aktive aus. */
    public function finish(): array
    {
        $state = $this->state() ?? throw new \RuntimeException('Es läuft kein Import.');
        if ($state['next'] < $state['chunks']) {
            throw new \RuntimeException('Der Import ist noch nicht vollständig.');
        }
        $this->db->exec('DROP TABLE IF EXISTS ' . self::OLD);
        $this->db->exec('RENAME TABLE ' . self::TABLE . ' TO ' . self::OLD . ', ' . self::NEW . ' TO ' . self::TABLE);
        $this->db->exec('DROP TABLE ' . self::OLD);
        $info = [
            'version' => $state['version'],
            'rows' => $state['rows'],
            'sources' => $state['sources'],
            'file' => $state['file'],
            'imported_at' => date('Y-m-d H:i:s'),
        ];
        $this->save(self::INFO, $info);
        $this->save(self::STATE, null);
        Log::write('daten', 'ok', "Eröffnungsdaten {$info['version']} eingespielt: " . number_format((int) $info['rows'], 0, ',', '.') . ' Einträge');
        return $info;
    }

    public function cancel(): void
    {
        $this->db->exec('DROP TABLE IF EXISTS ' . self::NEW);
        if ($this->state() !== null) {
            $this->save(self::STATE, null);
            Log::write('daten', 'abbruch', 'Import der Eröffnungsdaten abgebrochen');
        }
    }
}
