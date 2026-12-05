<?php
declare(strict_types=1);

namespace Schach;

use PDO;

defined('SCHACH') || exit;

/** Sichert einzelne Tabellen als gzip-SQL und spielt sie wieder ein. */
final class TableDump
{
    public static function dump(PDO $db, string $table, string $file): void
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
            throw new \InvalidArgumentException("Ungültiger Tabellenname: $table");
        }
        $gz = gzopen($file, 'wb6');
        if ($gz === false) {
            throw new \RuntimeException("Backup-Datei $file kann nicht angelegt werden.");
        }
        $create = $db->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
        gzwrite($gz, "DROP TABLE IF EXISTS `$table`;\n$create;\n");

        $st = $db->query("SELECT * FROM `$table`", PDO::FETCH_ASSOC);
        $batch = [];
        $cols = null;
        while (($row = $st->fetch()) !== false) {
            $cols ??= '(`' . implode('`,`', array_keys($row)) . '`)';
            $batch[] = '(' . implode(',', array_map(
                static fn($v) => $v === null ? 'NULL' : $db->quote((string) $v),
                array_values($row)
            )) . ')';
            if (count($batch) >= 500) {
                gzwrite($gz, "INSERT INTO `$table` $cols VALUES\n" . implode(",\n", $batch) . ";\n");
                $batch = [];
            }
        }
        if ($batch) {
            gzwrite($gz, "INSERT INTO `$table` $cols VALUES\n" . implode(",\n", $batch) . ";\n");
        }
        gzclose($gz);
    }

    public static function restore(PDO $db, string $file): void
    {
        $sql = gzdecode((string) file_get_contents($file));
        if ($sql === false) {
            throw new \RuntimeException("Backup-Datei $file ist beschädigt.");
        }
        Sql::runScript($db, $sql);
    }
}
