<?php
declare(strict_types=1);

/**
 * Gemeinsamer Einstiegspunkt für alle PHP-Seiten der Schachplattform.
 */

define('SCHACH', true);
define('SCHACH_INTERN', dirname(__DIR__));          // .../schach/_intern
define('SCHACH_ROOT', dirname(__DIR__, 2));          // .../schach
define('SCHACH_APP_ID', 'schach-plattform');

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'Schach\\')) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, 7)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

mb_internal_encoding('UTF-8');
date_default_timezone_set('Europe/Berlin');

if (!function_exists('e')) {
    /** HTML-Ausgabe escapen. */
    function e(?string $s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
