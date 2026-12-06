<?php
declare(strict_types=1);

namespace Schach;

defined('SCHACH') || exit;

/** Einfache Benachrichtigungen per PHP mail() (auf 1blu ohne weitere Einrichtung nutzbar). */
final class Mailer
{
    public static function valid(string $email): bool
    {
        return $email !== '' && strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /** Absolute Adresse der Plattform, z. B. https://sbck.de/schach/ */
    public static function baseUrl(): string
    {
        $host = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        return (Http::isHttps() ? 'https://' : 'http://') . $host . Http::basePath();
    }

    /** @return bool true, wenn der Server die Mail angenommen hat */
    public static function send(string $to, string $subject, string $text): bool
    {
        if (!self::valid($to) || !function_exists('mail')) {
            return false;
        }
        $host = preg_replace('/^www\./', '', preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')));
        $from = (string) Config::get('mail_von', '') ?: 'schach@' . $host;
        $headers = implode("\r\n", [
            'From: Schach <' . $from . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            'Auto-Submitted: auto-generated',
        ]);
        try {
            $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $text . "\n\n-- \nDeine Schachplattform\n", $headers);
        } catch (\Throwable) {
            $ok = false;
        }
        Log::write('mail', $ok ? 'ok' : 'fehler', ($ok ? 'Gesendet: ' : 'Nicht gesendet: ') . $subject);
        return $ok;
    }
}
