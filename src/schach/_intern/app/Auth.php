<?php
declare(strict_types=1);

namespace Schach;

defined('SCHACH') || exit;

/**
 * Anmeldung für die private Plattform (ein Passwort, kein Mehrnutzersystem).
 * Sitzung, „angemeldet bleiben“ per Token, „überall abmelden“, Sperre nach Fehlversuchen, CSRF-Schutz.
 */
final class Auth
{
    public const MAX_ATTEMPTS = 5;
    public const LOCK_MINUTES = 15;
    /** Ohne „angemeldet bleiben“: Abmeldung nach so vielen Sekunden ohne Aktivität. */
    public const IDLE_SECONDS = 8 * 3600;
    public const REMEMBER_DAYS = 30;
    public const SESSION_COOKIE = 'schach_sitzung';
    public const REMEMBER_COOKIE = 'schach_merken';
    public const TOKEN_TABLE = 'anmelde_token';

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        // Eigener Ordner für Sitzungsdateien: Auf Shared Hosting räumen sonst fremde Skripte
        // die gemeinsamen Sitzungen nach wenigen Minuten weg.
        $dir = SCHACH_INTERN . '/sitzungen';
        if ((is_dir($dir) || @mkdir($dir, 0700)) && is_writable($dir)) {
            session_save_path($dir);
            ini_set('session.gc_maxlifetime', (string) self::IDLE_SECONDS);
            ini_set('session.gc_probability', '1');
            ini_set('session.gc_divisor', '100');
        }
        session_name(self::SESSION_COOKIE);
        session_set_cookie_params(self::cookieOptions(0));
        session_start();
    }

    /** @return array{lifetime?:int,expires?:int,path:string,secure:bool,httponly:bool,samesite:string} */
    private static function cookieOptions(int $expires): array
    {
        $o = [
            'path' => Http::basePath(),
            'secure' => Http::isHttps(),
            'httponly' => true,
            'samesite' => 'Strict',
        ];
        return session_status() === PHP_SESSION_ACTIVE || $expires !== 0
            ? ['expires' => $expires] + $o
            : ['lifetime' => 0] + $o;
    }

    public static function loggedIn(): bool
    {
        self::startSession();
        $last = (int) ($_SESSION['last'] ?? 0);
        if (!empty($_SESSION['auth'])
            && time() - $last <= self::IDLE_SECONDS
            && (int) ($_SESSION['epoch'] ?? -1) === self::epoch()) {
            $_SESSION['last'] = time();
            return true;
        }
        unset($_SESSION['auth'], $_SESSION['last'], $_SESSION['epoch']);
        return self::loginFromCookie();
    }

    /** Antwortet Schnittstellen ohne Anmeldung mit 401. */
    public static function requireApi(): void
    {
        if (!self::loggedIn()) {
            Http::json(['error' => 'Bitte anmelden.', 'login' => true], 401);
        }
        // Sitzung freigeben, damit parallele Anfragen nicht aufeinander warten.
        session_write_close();
    }

    /** Zähler für „überall abmelden“: Sitzungen mit älterem Stand sind ungültig. */
    private static function epoch(): int
    {
        return (int) Config::get('session_epoch', 0);
    }

    private static function ipHash(): string
    {
        return hash('sha256', Http::clientIp() . '|' . (string) Config::get('secret', ''));
    }

    public static function lockedMinutes(): int
    {
        $db = Db::get();
        $st = $db->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip_hash = ? AND created_at > (NOW() - INTERVAL ' . self::LOCK_MINUTES . ' MINUTE)');
        $st->execute([self::ipHash()]);
        return (int) $st->fetchColumn() >= self::MAX_ATTEMPTS ? self::LOCK_MINUTES : 0;
    }

    /** @return string|null Fehlermeldung oder null bei Erfolg */
    public static function attempt(string $password, bool $remember = false): ?string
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
        self::markSession();
        if ($remember) {
            self::issueToken();
        }
        return null;
    }

    private static function markSession(): void
    {
        session_regenerate_id(true);
        $_SESSION['auth'] = true;
        $_SESSION['last'] = time();
        $_SESSION['epoch'] = self::epoch();
    }

    // ---------- „angemeldet bleiben“ ----------

    private static function tokenTableReady(): bool
    {
        try {
            return Db::tableExists(Db::get(), self::TOKEN_TABLE);
        } catch (\Throwable) {
            return false;
        }
    }

    /** Legt ein neues Token an (Selector + Prüfwert; in der Datenbank steht nur der Hash des Prüfwerts). */
    private static function issueToken(): void
    {
        if (!self::tokenTableReady()) {
            return;
        }
        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        $expires = time() + self::REMEMBER_DAYS * 86400;
        $agent = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 190);
        Db::get()->prepare('INSERT INTO ' . self::TOKEN_TABLE . ' (selector, token_hash, expires_at, created_at, last_used, agent)
            VALUES (?, ?, FROM_UNIXTIME(?), NOW(), NOW(), ?)')
            ->execute([$selector, hash('sha256', $validator), $expires, $agent]);
        setcookie(self::REMEMBER_COOKIE, "$selector:$validator", self::cookieOptions($expires));
        $_SESSION['token'] = $selector;
    }

    private static function loginFromCookie(): bool
    {
        $raw = (string) ($_COOKIE[self::REMEMBER_COOKIE] ?? '');
        if (!preg_match('/^([0-9a-f]{24}):([0-9a-f]{64})$/', $raw, $m) || !self::tokenTableReady()) {
            return false;
        }
        $db = Db::get();
        $db->exec('DELETE FROM ' . self::TOKEN_TABLE . ' WHERE expires_at < NOW()');
        $st = $db->prepare('SELECT token_hash FROM ' . self::TOKEN_TABLE . ' WHERE selector = ?');
        $st->execute([$m[1]]);
        $row = $st->fetch(\PDO::FETCH_NUM);
        if (!$row || !hash_equals((string) $row[0], hash('sha256', $m[2]))) {
            self::forgetCookie();
            return false;
        }
        // Das Token bleibt bis zum Ablauf gültig (kein Austausch, damit mehrere Tabs nach einem
        // Browser-Neustart sich nicht gegenseitig abmelden).
        $db->prepare('UPDATE ' . self::TOKEN_TABLE . ' SET last_used = NOW() WHERE selector = ?')->execute([$m[1]]);
        self::markSession();
        $_SESSION['token'] = $m[1];
        return true;
    }

    private static function forgetCookie(): void
    {
        if (isset($_COOKIE[self::REMEMBER_COOKIE])) {
            setcookie(self::REMEMBER_COOKIE, '', self::cookieOptions(time() - 3600));
            unset($_COOKIE[self::REMEMBER_COOKIE]);
        }
    }

    /** Anzahl Geräte, auf denen „angemeldet bleiben“ aktiv ist. */
    public static function rememberedDevices(): int
    {
        if (!self::tokenTableReady()) {
            return 0;
        }
        return (int) Db::get()->query('SELECT COUNT(*) FROM ' . self::TOKEN_TABLE . ' WHERE expires_at >= NOW()')->fetchColumn();
    }

    // ---------- Abmelden ----------

    public static function logout(): void
    {
        self::startSession();
        $raw = (string) ($_COOKIE[self::REMEMBER_COOKIE] ?? '');
        if (preg_match('/^([0-9a-f]{24}):/', $raw, $m) && self::tokenTableReady()) {
            Db::get()->prepare('DELETE FROM ' . self::TOKEN_TABLE . ' WHERE selector = ?')->execute([$m[1]]);
        }
        self::forgetCookie();
        $_SESSION = [];
        setcookie(self::SESSION_COOKIE, '', self::cookieOptions(time() - 3600));
        session_destroy();
    }

    /** Beendet alle Sitzungen und „angemeldet bleiben“ auf allen Geräten. Die eigene Sitzung bleibt auf Wunsch bestehen. */
    public static function logoutEverywhere(bool $keepCurrent): void
    {
        self::startSession();
        self::invalidateAll();
        self::forgetCookie();
        if ($keepCurrent) {
            self::markSession();
        } else {
            self::logout();
        }
    }

    /** Macht alle Sitzungen und Tokens ungültig, ohne die laufende Anfrage anzufassen. */
    public static function invalidateAll(): void
    {
        if (self::tokenTableReady()) {
            Db::get()->exec('DELETE FROM ' . self::TOKEN_TABLE);
        }
        Config::set('session_epoch', self::epoch() + 1);
    }

    // ---------- CSRF ----------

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
        $sent = (string) ($_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
        return $sent !== '' && hash_equals((string) ($_SESSION['csrf'] ?? ''), $sent);
    }
}
