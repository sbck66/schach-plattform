<?php
declare(strict_types=1);

namespace Schach;

use PDO;

defined('SCHACH') || exit;

/**
 * Führt nummerierte SQL-Migrationen aus _intern/migrations aus.
 * Datei "0002_name.sql" = Hinweg, optional "0002_name.down.sql" = Rückweg.
 */
final class Migrator
{
    public function __construct(private PDO $db, private string $dir = SCHACH_INTERN . '/migrations')
    {
    }

    public function ensureTable(): void
    {
        $this->db->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
            version VARCHAR(100) NOT NULL PRIMARY KEY,
            applied_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    /** @return list<string> */
    public function available(): array
    {
        $names = [];
        foreach (glob($this->dir . '/*.sql') ?: [] as $f) {
            $b = basename($f, '.sql');
            if (!str_ends_with($b, '.down') && preg_match('/^\d{4}_[a-z0-9_]+$/', $b)) {
                $names[] = $b;
            }
        }
        sort($names, SORT_STRING);
        return $names;
    }

    /** @return list<string> */
    public function applied(): array
    {
        $this->ensureTable();
        return $this->db->query('SELECT version FROM schema_migrations ORDER BY version')->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return list<string> */
    public function pending(): array
    {
        return array_values(array_diff($this->available(), $this->applied()));
    }

    /**
     * Führt alle offenen Migrationen aus.
     * $done wird nach jeder erfolgreichen Migration ergänzt, auch wenn eine spätere scheitert.
     *
     * @param list<string> $done
     */
    public function migrate(array &$done = []): void
    {
        foreach ($this->pending() as $name) {
            $sql = (string) file_get_contents($this->dir . '/' . $name . '.sql');
            try {
                Sql::runScript($this->db, $sql);
            } catch (\Throwable $e) {
                throw new \RuntimeException("Migration $name fehlgeschlagen: " . $e->getMessage(), 0, $e);
            }
            $st = $this->db->prepare('INSERT INTO schema_migrations (version, applied_at) VALUES (?, NOW())');
            $st->execute([$name]);
            $done[] = $name;
        }
    }

    /** Macht eine Migration rückgängig (falls ein .down.sql existiert) und löscht ihren Eintrag. */
    public function revert(string $name): void
    {
        $down = $this->dir . '/' . $name . '.down.sql';
        if (is_file($down)) {
            Sql::runScript($this->db, (string) file_get_contents($down));
        }
        $this->ensureTable();
        $st = $this->db->prepare('DELETE FROM schema_migrations WHERE version = ?');
        $st->execute([$name]);
    }
}
