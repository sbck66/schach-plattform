<?php
declare(strict_types=1);

namespace Schach;

defined('SCHACH') || exit;

final class Version
{
    public static function current(): string
    {
        $v = @file_get_contents(SCHACH_INTERN . '/VERSION');
        return $v === false ? '0.0.0' : trim($v);
    }

    public static function isValid(string $v): bool
    {
        return (bool) preg_match('/^\d+\.\d+\.\d+$/', $v);
    }

    public static function compare(string $a, string $b): int
    {
        return version_compare($a, $b);
    }
}
