<?php
declare(strict_types=1);

namespace Schach;

use ZipArchive;

defined('SCHACH') || exit;

/**
 * Ein Update-Paket (ZIP) mit manifest.json, files/ und optional CHANGELOG.md.
 *
 * manifest.json:
 * {
 *   "format": 1, "app": "schach-plattform", "type": "update",
 *   "version": "0.2.0", "min_version": "0.1.0", "created": "...",
 *   "files": {"index.php": "<sha256>", ...},
 *   "delete": ["alte/datei.php"],
 *   "backup_tables": ["settings"]
 * }
 */
final class Package
{
    /** Pfade, die ein Paket niemals anfassen darf. */
    public const PROTECTED = [
        '_intern/config.php',
        '_intern/maintenance.flag',
        '_intern/update.lock',
        '_intern/updates/',
        '_intern/backups/',
        '_intern/staging/',
    ];

    public array $manifest = [];
    public string $sha256 = '';
    public string $changelog = '';
    /** @var list<string> */
    public array $errors = [];
    /** @var list<string> */
    public array $warnings = [];

    private function __construct(public readonly string $path)
    {
    }

    public static function open(string $path): self
    {
        $p = new self($path);
        $p->sha256 = (string) hash_file('sha256', $path);
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            $p->errors[] = 'Die Datei ist kein gültiges ZIP-Archiv.';
            return $p;
        }
        $raw = $zip->getFromName('manifest.json');
        if ($raw === false) {
            $p->errors[] = 'manifest.json fehlt. Ist das wirklich ein Update-Paket der Schachplattform?';
        } else {
            $m = json_decode($raw, true);
            if (!is_array($m)) {
                $p->errors[] = 'manifest.json ist kein gültiges JSON.';
            } else {
                $p->manifest = $m;
            }
        }
        $cl = $zip->getFromName('CHANGELOG.md');
        $p->changelog = $cl === false ? '' : $cl;
        $zip->close();
        return $p;
    }

    public function version(): string
    {
        return (string) ($this->manifest['version'] ?? '?');
    }

    /** @return array<string,string> Pfad => sha256 */
    public function files(): array
    {
        $f = $this->manifest['files'] ?? [];
        return is_array($f) ? $f : [];
    }

    /** @return list<string> */
    public function deletes(): array
    {
        $d = $this->manifest['delete'] ?? [];
        return is_array($d) ? array_values(array_map('strval', $d)) : [];
    }

    /** @return list<string> */
    public function backupTables(): array
    {
        $t = $this->manifest['backup_tables'] ?? [];
        return is_array($t) ? array_values(array_map('strval', $t)) : [];
    }

    public static function isSafePath(string $rel): bool
    {
        if ($rel === '' || $rel[0] === '/' || str_contains($rel, '\\') || str_contains($rel, '//')) {
            return false;
        }
        if (!preg_match('#^[A-Za-z0-9._\-/]+$#', $rel)) {
            return false;
        }
        foreach (explode('/', $rel) as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..') {
                return false;
            }
        }
        foreach (self::PROTECTED as $prot) {
            if ($rel === rtrim($prot, '/') || (str_ends_with($prot, '/') && str_starts_with($rel, $prot))) {
                // .gitkeep in geschützten Ordnern ist erlaubt (legt nur den Ordner an)
                if (str_ends_with($rel, '/.gitkeep')) {
                    continue;
                }
                return false;
            }
        }
        return true;
    }

    /** Prüft Manifest, Versionen, Pfade und alle Prüfsummen. */
    public function validate(string $installed): bool
    {
        if ($this->errors) {
            return false;
        }
        $m = $this->manifest;
        if (($m['format'] ?? null) !== 1) {
            $this->errors[] = 'Unbekanntes Paketformat.';
        }
        if (($m['app'] ?? null) !== SCHACH_APP_ID) {
            $this->errors[] = 'Das Paket gehört nicht zur Schachplattform.';
        }
        if (($m['type'] ?? null) === 'data') {
            return $this->validateData($installed);
        }
        if (($m['type'] ?? null) !== 'update') {
            $this->errors[] = 'Paket-Typ "' . ($m['type'] ?? '?') . '" wird von dieser Version nicht unterstützt.';
        }
        $v = (string) ($m['version'] ?? '');
        $min = (string) ($m['min_version'] ?? '');
        if (!Version::isValid($v) || !Version::isValid($min)) {
            $this->errors[] = 'Versionsangaben im Manifest sind ungültig.';
        } else {
            if (Version::compare($installed, $min) < 0) {
                $this->errors[] = "Dieses Update setzt mindestens Version $min voraus, installiert ist $installed. Bitte zuerst die fehlenden Updates einspielen.";
            }
            if (Version::compare($v, $installed) <= 0) {
                $this->errors[] = "Version $v ist nicht neuer als die installierte Version $installed.";
            }
        }
        if (!$this->files() && !$this->deletes()) {
            $this->errors[] = 'Das Paket enthält keine Änderungen.';
        }
        foreach (array_merge(array_keys($this->files()), $this->deletes()) as $rel) {
            if (!self::isSafePath((string) $rel)) {
                $this->errors[] = "Unzulässiger Pfad im Paket: $rel";
            }
        }
        foreach ($this->backupTables() as $t) {
            if (!preg_match('/^[A-Za-z0-9_]+$/', $t)) {
                $this->errors[] = "Ungültiger Tabellenname: $t";
            }
        }
        if (!$this->errors) {
            $this->verifyHashes();
        }
        return !$this->errors;
    }

    public function isData(): bool
    {
        return ($this->manifest['type'] ?? null) === 'data';
    }

    /**
     * Datenpaket (type "data"):
     * {"format":1, "app":"schach-plattform", "type":"data", "dataset":"eroeffnungen",
     *  "version":"2026.12", "min_version":"0.4.0", "created":"...", "rows":123,
     *  "chunks":[{"name":"data/0001.tsv","rows":50000,"sha256":"..."}], "sources":{...}}
     */
    private function validateData(string $installed): bool
    {
        $m = $this->manifest;
        if (($m['dataset'] ?? null) !== 'eroeffnungen') {
            $this->errors[] = 'Unbekannter Datensatz "' . ($m['dataset'] ?? '?') . '".';
        }
        $min = (string) ($m['min_version'] ?? '');
        if (!Version::isValid($min)) {
            $this->errors[] = 'Mindestversion im Manifest ist ungültig.';
        } elseif (Version::compare($installed, $min) < 0) {
            $this->errors[] = "Dieses Datenpaket setzt mindestens Version $min voraus, installiert ist $installed. Bitte zuerst das Programm-Update einspielen.";
        }
        if (!preg_match('/^[0-9A-Za-z.\-]{1,32}$/', (string) ($m['version'] ?? ''))) {
            $this->errors[] = 'Datenstand im Manifest ist ungültig.';
        }
        $chunks = $this->chunks();
        if (!$chunks) {
            $this->errors[] = 'Das Datenpaket enthält keine Daten.';
        }
        foreach ($chunks as $c) {
            if (!preg_match('#^data/[0-9]{4,6}\.tsv$#', $c['name']) || !preg_match('/^[0-9a-f]{64}$/', $c['sha256'])) {
                $this->errors[] = 'Ungültiger Eintrag im Datenpaket: ' . $c['name'];
                break;
            }
        }
        if (!$this->errors) {
            $zip = new ZipArchive();
            $zip->open($this->path, ZipArchive::RDONLY);
            foreach ($chunks as $c) {
                if ($zip->locateName($c['name']) === false) {
                    $this->errors[] = 'Datei fehlt im Paket: ' . $c['name'];
                }
            }
            $zip->close();
        }
        return !$this->errors;
    }

    /** @return list<array{name:string,rows:int,sha256:string}> */
    public function chunks(): array
    {
        $out = [];
        foreach ((array) ($this->manifest['chunks'] ?? []) as $c) {
            if (is_array($c)) {
                $out[] = ['name' => (string) ($c['name'] ?? ''), 'rows' => (int) ($c['rows'] ?? 0), 'sha256' => strtolower((string) ($c['sha256'] ?? ''))];
            }
        }
        return $out;
    }

    /** Liest einen Datenblock und prüft seine Prüfsumme. */
    public function readChunk(int $i): string
    {
        $c = $this->chunks()[$i] ?? null;
        if ($c === null) {
            throw new \RuntimeException("Datenblock $i fehlt.");
        }
        $zip = new ZipArchive();
        if ($zip->open($this->path, ZipArchive::RDONLY) !== true) {
            throw new \RuntimeException('Paket kann nicht geöffnet werden.');
        }
        $data = $zip->getFromName($c['name']);
        $zip->close();
        if ($data === false || !hash_equals($c['sha256'], hash('sha256', $data))) {
            throw new \RuntimeException('Prüfsumme stimmt nicht: ' . $c['name'] . ' (Datei beschädigt oder verändert)');
        }
        return $data;
    }

    private function verifyHashes(): void
    {
        $zip = new ZipArchive();
        $zip->open($this->path, ZipArchive::RDONLY);
        foreach ($this->files() as $rel => $hash) {
            $stream = $zip->getStream('files/' . $rel);
            if ($stream === false) {
                $this->errors[] = "Datei fehlt im Paket: $rel";
                continue;
            }
            $ctx = hash_init('sha256');
            hash_update_stream($ctx, $stream);
            fclose($stream);
            if (!hash_equals(strtolower((string) $hash), hash_final($ctx))) {
                $this->errors[] = "Prüfsumme stimmt nicht: $rel (Datei beschädigt oder verändert)";
            }
        }
        $zip->close();
    }

    /** Entpackt alle Dateien nach $dir und prüft dabei erneut die Prüfsummen. */
    public function extractTo(string $dir): void
    {
        $zip = new ZipArchive();
        if ($zip->open($this->path, ZipArchive::RDONLY) !== true) {
            throw new \RuntimeException('Paket kann nicht geöffnet werden.');
        }
        try {
            foreach ($this->files() as $rel => $hash) {
                $target = $dir . '/' . $rel;
                if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true) && !is_dir(dirname($target))) {
                    throw new \RuntimeException("Ordner für $rel kann nicht angelegt werden.");
                }
                $in = $zip->getStream('files/' . $rel);
                $out = fopen($target, 'wb');
                if ($in === false || $out === false) {
                    throw new \RuntimeException("Datei $rel kann nicht entpackt werden.");
                }
                stream_copy_to_stream($in, $out);
                fclose($in);
                fclose($out);
                if (!hash_equals(strtolower((string) $hash), (string) hash_file('sha256', $target))) {
                    throw new \RuntimeException("Prüfsumme nach dem Entpacken falsch: $rel");
                }
            }
        } finally {
            $zip->close();
        }
    }
}
