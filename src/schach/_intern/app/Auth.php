<?php
declare(strict_types=1);

namespace Schach;

defined('SCHACH') || exit;

/** Anmeldung für den Admin-Bereich, Sperre nach Fehlversuchen, CSRF-Schutz. */
final class Auth
{
    public const MAX_ATTEMPTS = 5;
    public const LOCK_MINUTES = 15;
    public const IDLE_SECONDS = 7200;

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $path = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/') . '/';
        session_name('schach_admin');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => $path,
            'secure' => Http::isHttps(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        session_start();
    }

    public static function loggedIn(): bool
    {
        self::startSession();
        $last = (int) ($_SESSION['admin_last'] ?? 0);
        if (empty($_SESSION['admin']) || time() - $last > self::IDLE_SECONDS) {
            unset($_SESSION['admin'], $_SESSION['admin_last']);
            return false;
        }
        $_SESSION['admin_last'] = time();
        return true;
    }

    private static function ipHash(): string
    {
        return hash('sha256', Http::clientIp() . '|' . (string) Config::get('secret', ''));
    }

    public static function lockedMinutes(): int
    {
        $db = Db::get();
        $st = $db->prepare('SELECT COUNT(*), MAX(created_at) FROM login_attempts WHERE ip_hash = ? AND created_at > (NOW() - INTERVAL ' . self::LOCK_MINUTES . ' MINUTE)');
        $st->execute([self::ipHash()]);
        [$count] = $st->fetch(\PDO::FETCH_NUM);
        return (int) $count >= self::MAX_ATTEMPTS ? self::LOCK_MINUTES : 0;
    }

    /** @return string|null Fehlermeldung oder null bei Erfolg */
    public static function attempt(string $password): ?string
    {
        self::startSession();
        $db = Db::get();
        $db->exec('DELETE FROM login_attempts WHERE created_at < (NOW() - INTERVAL 1 DAY)');
        if (self::lockedMinutes() > 0) {
            return 'Zu viele Fehlversuche. Bitte ' . self::LOCK_MINUTES . ' Minuten warten.';
        }
        $hash = (string) Config::get('admin_hash', '');
        if ($hash === '' || !password_verify($password, $hash)) {
            $db->prepare('INSERT INTO login_attempts (ip_hash, created_at) VALUES (?, NOW())')->execute([self::ipHash()]);
            Log::write('login', 'fehler', 'Falsches Passwort');
            return 'Das Passwort ist falsch.';
        }
        $db->prepare('DELETE FROM login_attempts WHERE ip_hash = ?')->execute([self::ipHash()]);
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            Config::set('admin_hash', password_hash($password, PASSWORD_DEFAULT));
        }
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        $_SESSION['admin_last'] = time();
        return null;
    }

    public static function logout(): void
    {
        self::startSession();
        $_SESSION = [];
        session_destroy();
    }

    public static function csrfToken(): string
    {
        self::startSession();
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['csrf'];
    }

    public static function csrfField(): string
    {
        return '<input type="hidden" name="csrf" value="' . e(self::csrfToken()) . '">';
    }

    public static function checkCsrf(): bool
    {
        self::startSession();
        $sent = (string) ($_POST['csrf'] ?? '');
        return $sent !== '' && hash_equals((string) ($_SESSION['csrf'] ?? ''), $sent);
    }
}
