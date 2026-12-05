<?php
declare(strict_types=1);

namespace Schach;

defined('SCHACH') || exit;

/** Liest und schreibt _intern/config.php (wird nie von Updates überschrieben). */
final class Config
{
    private static ?array $cache = null;

    public static function path(): string
    {
        return SCHACH_INTERN . '/config.php';
    }

    public static function exists(): bool
    {
        return is_file(self::path());
    }

    public static function all(): array
    {
        if (self::$cache === null) {
            if (!self::exists()) {
                throw new \RuntimeException('Die Plattform ist noch nicht installiert.');
            }
            $data = require self::path();
            if (!is_array($data)) {
                throw new \RuntimeException('config.php ist beschädigt.');
            }
            self::$cache = $data;
        }
        return self::$cache;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::all()[$key] ?? $default;
    }

    /** Schreibt die komplette Konfiguration atomar. */
    public static function write(array $data): void
    {
        $php = "<?php\n"
            . "// Automatisch erzeugt. Wird von Updates nie überschrieben.\n"
            . "defined('SCHACH') || exit;\n\n"
            . 'return ' . var_export($data, true) . ";\n";
        $tmp = self::path() . '.tmp';
        if (file_put_contents($tmp, $php, LOCK_EX) === false) {
            throw new \RuntimeException('config.php konnte nicht geschrieben werden (Schreibrechte für _intern prüfen).');
        }
        @chmod($tmp, 0600);
        if (!rename($tmp, self::path())) {
            @unlink($tmp);
            throw new \RuntimeException('config.php konnte nicht ersetzt werden.');
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate(self::path(), true);
        }
        self::$cache = $data;
    }

    public static function set(string $key, mixed $value): void
    {
        $data = self::all();
        $data[$key] = $value;
        self::write($data);
    }
}
