<?php
declare(strict_types=1);

namespace Schach;

use PDO;

defined('SCHACH') || exit;

final class Db
{
    private static ?PDO $pdo = null;

    public static function connect(string $host, int $port, string $name, string $user, string $pass): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $name);
        return new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    public static function get(): PDO
    {
        if (self::$pdo === null) {
            $c = Config::all();
            self::$pdo = self::connect(
                (string) $c['db_host'],
                (int) ($c['db_port'] ?? 3306),
                (string) $c['db_name'],
                (string) $c['db_user'],
                (string) $c['db_pass']
            );
        }
        return self::$pdo;
    }

    public static function tableExists(PDO $db, string $table): bool
    {
        $st = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
        $st->execute([$table]);
        return (int) $st->fetchColumn() > 0;
    }
}
