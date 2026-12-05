<?php
declare(strict_types=1);

namespace Schach;

use PDO;

defined('SCHACH') || exit;

/**
 * Spielt Update-Pakete ein, legt vorher Backups an und kann sie zurücksetzen.
 */
final class Updater
{
    /** @var resource|null */
    private $lock = null;

    public function __construct(private PDO $db)
    {
    }

    public static function updatesDir(): string
    {
        return SCHACH_INTERN . '/updates';
    }

    public static function backupsDir(): string
    {
        return SCHACH_INTERN . '/backups';
    }

    public static function validName(string $name): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9._\-]+\.zip$/', $name) && !str_starts_with($name, '.');
    }

    /** @return list<array{name:string,size:int,mtime:int}> */
    public function listPackages(): array
    {
        $out = [];
        foreach (glob(self::updatesDir() . '/*.zip') ?: [] as $f) {
            $out[] = ['name' => basename($f), 'size' => (int) filesize($f), 'mtime' => (int) filemtime($f)];
        }
        usort($out, static fn($a, $b) => $b['mtime'] <=> $a['mtime']);
        return $out;
    }

    public function packagePath(string $name): string
    {
        if (!self::validName($name) || !is_file(self::updatesDir() . '/' . $name)) {
            throw new \RuntimeException('Paket nicht gefunden.');
        }
        return self::updatesDir() . '/' . $name;
    }

    /** Übernimmt eine hochgeladene Datei aus $_FILES. Gibt den Dateinamen zurück. */
    public function storeUpload(array $file): string
    {
        $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err !== UPLOAD_ERR_OK) {
            throw new \RuntimeException(match ($err) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Die Datei ist größer als das Upload-Limit des Servers. Bitte per FTP nach _intern/updates/ hochladen.',
                UPLOAD_ERR_NO_FILE => 'Es wurde keine Datei ausgewählt.',
                UPLOAD_ERR_PARTIAL => 'Die Datei kam nur teilweise an. Bitte erneut versuchen.',
                default => "Upload-Fehler (Code $err).",
            });
        }
        $name = basename((string) $file['name']);
        $name = preg_replace('/[^A-Za-z0-9._\-]/', '_', $name) ?? 'paket.zip';
        if (!self::validName($name)) {
            throw new \RuntimeException('Bitte eine .zip-Datei hochladen.');
        }
        if (!move_uploaded_file((string) $file['tmp_name'], self::updatesDir() . '/' . $name)) {
            throw new \RuntimeException('Die Datei konnte nicht gespeichert werden (Schreibrechte für _intern/updates prüfen).');
        }
        return $name;
    }

    public function deletePackage(string $name): void
    {
        @unlink($this->packagePath($name));
    }

    /** @return list<array<string,mixed>> neueste zuerst */
    public function listBackups(): array
    {
        $out = [];
        foreach (glob(self::backupsDir() . '/*/backup.json') ?: [] as $f) {
            $m = json_decode((string) file_get_contents($f), true);
            if (is_array($m)) {
                $m['size'] = self::dirSize(dirname($f));
                $out[] = $m;
            }
        }
        usort($out, static fn($a, $b) => strcmp((string) $b['id'], (string) $a['id']));
        return $out;
    }

    /**
     * Spielt ein Paket ein. Bei einem Fehler wird automatisch zurückgesetzt.
     * @return array<string,mixed> Backup-Metadaten
     */
    public function apply(string $name): array
    {
        $this->acquireLock();
        $pkg = Package::open($this->packagePath($name));
        $from = Version::current();
        if ($pkg->isData()) {
            $this->releaseLock();
            throw new \RuntimeException('Das ist ein Datenpaket. Bitte unter „Daten“ importieren.');
        }
        if (!$pkg->validate($from)) {
            $this->releaseLock();
            throw new \RuntimeException(implode("\n", $pkg->errors));
        }
        $to = $pkg->version();

        @set_time_limit(600);
        ignore_user_abort(true);

        $id = date('Ymd-His') . '_' . $from . '_' . $to;
        $bdir = self::backupsDir() . '/' . $id;
        $staging = SCHACH_INTERN . '/staging/' . $id;
        $meta = [
            'id' => $id, 'from' => $from, 'to' => $to,
            'package' => $name, 'package_sha256' => $pkg->sha256,
            'created_at' => date('c'), 'status' => 'running',
            'saved_files' => [], 'new_files' => [], 'deleted_files' => [],
            'tables' => [], 'migrations' => [], 'error' => null,
        ];

        Maintenance::on("Update $from → $to");
        try {
            self::mkdir($bdir . '/files');
            self::mkdir($bdir . '/tables');

            // 1. Betroffene Dateien sichern
            foreach (array_unique(array_merge(array_keys($pkg->files()), $pkg->deletes())) as $rel) {
                $abs = SCHACH_ROOT . '/' . $rel;
                if (is_file($abs)) {
                    self::copyFile($abs, $bdir . '/files/' . $rel);
                    $meta['saved_files'][] = $rel;
                } elseif (isset($pkg->files()[$rel])) {
                    $meta['new_files'][] = $rel;
                }
            }
            // 2. Betroffene Tabellen sichern
            foreach ($pkg->backupTables() as $t) {
                if (Db::tableExists($this->db, $t)) {
                    TableDump::dump($this->db, $t, $bdir . '/tables/' . $t . '.sql.gz');
                    $meta['tables'][] = $t;
                }
            }
            $this->saveMeta($bdir, $meta);

            // 3. Entpacken in einen Zwischenordner (prüft Prüfsummen erneut)
            $pkg->extractTo($staging);

            // 4. Dateien an ihren Platz verschieben
            foreach (array_keys($pkg->files()) as $rel) {
                $abs = SCHACH_ROOT . '/' . $rel;
                self::mkdir(dirname($abs));
                if (!@rename($staging . '/' . $rel, $abs)) {
                    self::copyFile($staging . '/' . $rel, $abs);
                }
            }
            // 5. Veraltete Dateien löschen
            foreach ($pkg->deletes() as $rel) {
                $abs = SCHACH_ROOT . '/' . $rel;
                if (is_file($abs) && !@unlink($abs)) {
                    throw new \RuntimeException("Datei $rel kann nicht gelöscht werden.");
                }
                $meta['deleted_files'][] = $rel;
            }
            self::resetOpcache();

            // 6. Datenbank-Migrationen
            $done = [];
            try {
                (new Migrator($this->db))->migrate($done);
            } finally {
                $meta['migrations'] = $done;
            }

            $meta['status'] = 'done';
            $this->saveMeta($bdir, $meta);
            Log::write('update', 'ok', "Paket $name eingespielt", $from, $to);
            return $meta;
        } catch (\Throwable $e) {
            $meta['error'] = $e->getMessage();
            try {
                $this->restore($meta, $bdir);
                $meta['status'] = 'rolled_back';
                $msg = 'Update fehlgeschlagen, alter Stand wurde wiederhergestellt: ' . $e->getMessage();
            } catch (\Throwable $e2) {
                $meta['status'] = 'rollback_failed';
                $meta['error'] .= ' | Zurücksetzen fehlgeschlagen: ' . $e2->getMessage();
                $msg = 'Update UND automatisches Zurücksetzen fehlgeschlagen: ' . $meta['error'];
            }
            $this->saveMeta($bdir, $meta);
            Log::write('update', 'fehler', $msg, $from, $to);
            throw new \RuntimeException($msg, 0, $e);
        } finally {
            self::rrmdir($staging);
            @rmdir(SCHACH_INTERN . '/staging');
            Maintenance::off();
            $this->releaseLock();
        }
    }

    /** Setzt ein erfolgreich eingespieltes Update zurück (nur das zuletzt eingespielte). */
    public function rollback(string $id): array
    {
        if (!preg_match('/^[0-9A-Za-z._\-]+$/', $id)) {
            throw new \RuntimeException('Ungültige Sicherung.');
        }
        $bdir = self::backupsDir() . '/' . $id;
        $meta = json_decode((string) @file_get_contents($bdir . '/backup.json'), true);
        if (!is_array($meta)) {
            throw new \RuntimeException('Sicherung nicht gefunden.');
        }
        if (($meta['status'] ?? '') !== 'done') {
            throw new \RuntimeException('Diese Sicherung kann nicht zurückgespielt werden (Status: ' . ($meta['status'] ?? '?') . ').');
        }
        $current = Version::current();
        if ($current !== $meta['to']) {
            throw new \RuntimeException("Installiert ist $current, die Sicherung gehört zum Update auf {$meta['to']}. Bitte zuerst neuere Updates zurücksetzen.");
        }

        $this->acquireLock();
        @set_time_limit(600);
        ignore_user_abort(true);
        Maintenance::on("Zurücksetzen auf {$meta['from']}");
        try {
            $this->restore($meta, $bdir);
            $meta['status'] = 'rolled_back';
            $meta['rolled_back_at'] = date('c');
            $this->saveMeta($bdir, $meta);
            Log::write('rollback', 'ok', "Zurückgesetzt auf {$meta['from']}", $meta['to'], $meta['from']);
            return $meta;
        } catch (\Throwable $e) {
            Log::write('rollback', 'fehler', $e->getMessage(), $meta['to'], $meta['from']);
            throw $e;
        } finally {
            Maintenance::off();
            $this->releaseLock();
        }
    }

    public function deleteBackup(string $id): void
    {
        if (!preg_match('/^[0-9A-Za-z._\-]+$/', $id) || !is_dir(self::backupsDir() . '/' . $id)) {
            throw new \RuntimeException('Sicherung nicht gefunden.');
        }
        self::rrmdir(self::backupsDir() . '/' . $id);
    }

    /** Stellt Dateien und Datenbank aus einer Sicherung wieder her. */
    private function restore(array $meta, string $bdir): void
    {
        $migrator = new Migrator($this->db);
        // Migrationen rückwärts (solange die neuen .down.sql-Dateien noch da sind)
        foreach (array_reverse($meta['migrations'] ?? []) as $name) {
            $migrator->revert((string) $name);
        }
        foreach ($meta['tables'] ?? [] as $t) {
            TableDump::restore($this->db, $bdir . '/tables/' . $t . '.sql.gz');
        }
        foreach ($meta['new_files'] ?? [] as $rel) {
            $abs = SCHACH_ROOT . '/' . $rel;
            if (is_file($abs)) {
                @unlink($abs);
            }
        }
        foreach ($meta['saved_files'] ?? [] as $rel) {
            self::copyFile($bdir . '/files/' . $rel, SCHACH_ROOT . '/' . $rel);
        }
        self::resetOpcache();
    }

    private function saveMeta(string $bdir, array $meta): void
    {
        file_put_contents($bdir . '/backup.json', json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function acquireLock(): void
    {
        $this->lock = fopen(SCHACH_INTERN . '/update.lock', 'c');
        if ($this->lock === false || !flock($this->lock, LOCK_EX | LOCK_NB)) {
            throw new \RuntimeException('Es läuft bereits ein Update. Bitte warten.');
        }
    }

    private function releaseLock(): void
    {
        if ($this->lock) {
            flock($this->lock, LOCK_UN);
            fclose($this->lock);
            $this->lock = null;
        }
    }

    private static function mkdir(string $dir): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException("Ordner $dir kann nicht angelegt werden.");
        }
    }

    private static function copyFile(string $src, string $dst): void
    {
        self::mkdir(dirname($dst));
        $tmp = $dst . '.tmp-' . bin2hex(random_bytes(4));
        if (!copy($src, $tmp) || !rename($tmp, $dst)) {
            @unlink($tmp);
            throw new \RuntimeException("Datei $dst kann nicht geschrieben werden.");
        }
    }

    private static function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }

    private static function dirSize(string $dir): int
    {
        $size = 0;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $size += $f->getSize();
        }
        return $size;
    }

    private static function resetOpcache(): void
    {
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        clearstatcache(true);
    }
}
