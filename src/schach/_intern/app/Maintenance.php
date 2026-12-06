<?php
declare(strict_types=1);

namespace Schach;

defined('SCHACH') || exit;

/** Wartungsmodus: solange die Datei existiert, sehen Besucher eine Hinweisseite. */
final class Maintenance
{
    public static function flag(): string
    {
        return SCHACH_INTERN . '/maintenance.flag';
    }

    public static function active(): bool
    {
        return is_file(self::flag());
    }

    public static function on(string $reason = 'Update'): void
    {
        file_put_contents(self::flag(), date('c') . ' ' . $reason);
    }

    public static function off(): void
    {
        if (is_file(self::flag())) {
            @unlink(self::flag());
        }
    }

    public static function renderPage(): void
    {
        http_response_code(503);
        header('Retry-After: 60');
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>Wartung – Schach</title>'
            . '<style>body{font-family:system-ui,sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;background:#f4f1ea;color:#222}'
            . 'main{text-align:center;padding:2rem}h1{font-size:1.6rem}</style></head><body><main>'
            . '<h1>&#9822; Kurze Wartungspause</h1><p>Die Schachplattform wird gerade aktualisiert. Bitte in einer Minute neu laden.</p>'
            . '<p><small>Den Wartungsmodus schaltest du in der <a href="' . e(Http::basePath() . '?p=home') . '">Verwaltung</a> aus.</small></p>'
            . '</main></body></html>';
    }
}
