<?php
declare(strict_types=1);

namespace Schach;

defined('SCHACH') || exit;

/** Einfaches HTML-Gerüst für Installer und Admin-Bereich. */
final class Layout
{
    /** @param array<string,string> $nav Link => Titel */
    public static function page(string $title, string $body, array $nav = [], string $active = ''): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header("Content-Security-Policy: frame-ancestors 'none'");
        header('Cache-Control: no-store');
        $links = '';
        foreach ($nav as $href => $label) {
            $cls = $href === $active ? ' class="aktiv"' : '';
            $links .= '<a href="' . e($href) . '"' . $cls . '>' . e($label) . '</a>';
        }
        $flash = self::takeFlash();
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex,nofollow">'
            . '<title>' . e($title) . ' – Schach-Verwaltung</title>'
            . '<link rel="stylesheet" href="' . e(self::assetBase()) . 'admin.css?v=' . e(Version::current()) . '">'
            . '</head><body><header><div class="logo">&#9822; Schach-Verwaltung</div><nav>' . $links . '</nav></header>'
            . '<main><h1>' . e($title) . '</h1>' . $flash . $body . '</main>'
            . '<footer>Version ' . e(Version::current()) . '</footer></body></html>';
    }

    /** Pfad zum gemeinsamen Stylesheet (liegt in /admin). */
    private static function assetBase(): string
    {
        $script = $_SERVER['SCRIPT_NAME'] ?? '/admin/index.php';
        $base = rtrim(dirname(dirname($script)), '/');
        return $base . '/admin/';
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
