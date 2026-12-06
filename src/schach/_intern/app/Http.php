<?php
declare(strict_types=1);

namespace Schach;

defined('SCHACH') || exit;

final class Http
{
    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443')
            || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    }

    /** URL-Pfad des Plattform-Ordners mit Schrägstrich am Ende, z. B. "/schach/". */
    public static function basePath(): string
    {
        $dir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
        if (preg_match('#/(api|admin|install)$#', $dir)) {
            $dir = dirname($dir);
        }
        return rtrim($dir, '/') . '/';
    }

    /** Leitet auf HTTPS um, wenn die Installation das verlangt. */
    public static function requireHttps(bool $force): void
    {
        if ($force && !self::isHttps() && PHP_SAPI !== 'cli') {
            $host = $_SERVER['HTTP_HOST'] ?? '';
            header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
            exit;
        }
    }

    public static function json(array $data, int $status = 200, string $cache = 'no-store'): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: ' . $cache);
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function redirect(string $url): never
    {
        header('Location: ' . $url, true, 303);
        exit;
    }

    public static function clientIp(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public static function iniBytes(string $key): int
    {
        $v = trim((string) ini_get($key));
        if ($v === '' || $v === '-1') {
            return -1;
        }
        $n = (int) $v;
        return match (strtolower(substr($v, -1))) {
            'g' => $n * 1024 ** 3,
            'm' => $n * 1024 ** 2,
            'k' => $n * 1024,
            default => $n,
        };
    }

    public static function formatBytes(int $b): string
    {
        if ($b < 0) {
            return 'unbegrenzt';
        }
        $u = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        $x = (float) $b;
        while ($x >= 1024 && $i < 3) {
            $x /= 1024;
            $i++;
        }
        return number_format($x, $i === 0 ? 0 : 1, ',', '.') . ' ' . $u[$i];
    }
}
