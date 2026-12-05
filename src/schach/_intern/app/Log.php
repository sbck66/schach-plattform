<?php
declare(strict_types=1);

namespace Schach;

defined('SCHACH') || exit;

/** Protokoll für Updates und Verwaltungsaktionen (Datenbank, mit Datei als Rückfallebene). */
final class Log
{
    public static function write(string $action, string $status, string $message = '', ?string $from = null, ?string $to = null): void
    {
        $line = sprintf("%s\t%s\t%s\t%s→%s\t%s\n", date('c'), $action, $status, $from ?? '-', $to ?? '-', str_replace("\n", ' ', $message));
        @file_put_contents(SCHACH_INTERN . '/backups/update.log', $line, FILE_APPEND | LOCK_EX);
        try {
            $st = Db::get()->prepare('INSERT INTO update_log (created_at, action, status, from_version, to_version, message) VALUES (NOW(), ?, ?, ?, ?, ?)');
            $st->execute([$action, $status, $from, $to, mb_substr($message, 0, 4000)]);
        } catch (\Throwable) {
            // Datei-Log reicht als Rückfallebene.
        }
    }

    /** @return list<array<string,mixed>> */
    public static function recent(int $limit = 100): array
    {
        try {
            $st = Db::get()->prepare('SELECT * FROM update_log ORDER BY id DESC LIMIT ?');
            $st->bindValue(1, $limit, \PDO::PARAM_INT);
            $st->execute();
            return $st->fetchAll();
        } catch (\Throwable) {
            return [];
        }
    }
}
