<?php
declare(strict_types=1);

namespace Schach;

defined('SCHACH') || exit;

/** Einfaches HTML-Gerüst für Installer, Anmeldung und Verwaltung. */
final class Layout
{
    /** Zeigt oben das Menü der App (Spielen, Analyse, …), sobald man angemeldet ist. */
    public static bool $appNav = false;
    /** Zusätzliche CSS-Klasse für <main>, z. B. „anmelden“. */
    public static string $mainClass = '';

    /** @param array<string,string> $nav Link => Titel (Unterpunkte der Verwaltung) */
    public static function page(string $title, string $body, array $nav = [], string $active = ''): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header("Content-Security-Policy: frame-ancestors 'none'");
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');
        $base = Http::basePath();
        $top = '';
        if (self::$appNav) {
            $items = [
                $base . '#/' => 'Spielen',
                $base . '#/analyse' => 'Analyse',
                $base . '#/eroeffnungen' => 'Eröffnungen',
                $base . '?p=home' => 'Verwaltung',
            ];
            foreach ($items as $href => $label) {
                $cls = $label === 'Verwaltung' ? ' class="aktiv" aria-current="page"' : '';
                $top .= '<a href="' . e($href) . '"' . $cls . '>' . e($label) . '</a>';
            }
            $top = '<nav aria-label="Bereiche">' . $top . '</nav>'
                . '<a class="abmelden" href="' . e($base . '?p=abmelden') . '">Abmelden</a>';
        }
        $sub = '';
        foreach ($nav as $href => $label) {
            $cls = $href === $active ? ' class="aktiv"' : '';
            $sub .= '<a href="' . e($href) . '"' . $cls . '>' . e($label) . '</a>';
        }
        $flash = self::takeFlash();
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex,nofollow">'
            . '<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 100 100\'%3E%3Ctext y=\'.9em\' font-size=\'90\'%3E%E2%99%9E%3C/text%3E%3C/svg%3E">'
            . '<script>try{var t=JSON.parse(localStorage.getItem(\'schach.einstellungen.v1\')||\'{}\').theme;'
            . 'if(t===\'hell\'||t===\'dunkel\')document.documentElement.dataset.theme=t}catch(e){}</script>'
            . '<title>' . e($title) . ' – Schach</title>'
            . '<link rel="stylesheet" href="' . e($base) . 'verwaltung.css?v=' . e(Version::current()) . '">'
            . '</head><body><header><a class="logo" href="' . e($base) . '">&#9822; Schach</a>' . $top . '</header>'
            . ($sub !== '' ? '<nav class="unter" aria-label="Verwaltung">' . $sub . '</nav>' : '')
            . '<main' . (self::$mainClass !== '' ? ' class="' . e(self::$mainClass) . '"' : '') . '><h1>' . e($title) . '</h1>' . $flash . $body . '</main>'
            . '<footer>Version ' . e(Version::current()) . '</footer></body></html>';
    }

    public static function flash(string $type, string $msg): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['flash'][] = [$type, $msg];
        }
    }

    private static function takeFlash(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['flash'])) {
            return '';
        }
        $html = '';
        foreach ($_SESSION['flash'] as [$type, $msg]) {
            $html .= '<div class="meldung ' . e($type) . '">' . nl2br(e($msg)) . '</div>';
        }
        unset($_SESSION['flash']);
        return $html;
    }
}
