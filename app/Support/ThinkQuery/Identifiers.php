<?php

namespace App\Support\ThinkQuery;

use InvalidArgumentException;

/** Ordinary query arguments are identifiers; SQL belongs in explicitly named Raw APIs. */
final class Identifiers
{
    private const PART = '(?:[A-Za-z_][A-Za-z0-9_]*|`[A-Za-z_][A-Za-z0-9_]*`)';

    public static function column(string $value, bool $wildcard = false): string
    {
        $value = trim($value);
        $last = $wildcard ? '(?:'.self::PART.'|\*)' : self::PART;
        if (!preg_match('/\A(?:'.self::PART.'\.)?'.$last.'\z/D', $value)) {
            throw new InvalidArgumentException('Expected a column identifier; use an explicit Raw API for SQL.');
        }

        return str_replace('`', '', $value);
    }

    public static function name(string $value): string
    {
        $name = self::column($value);
        if (str_contains($name, '.')) {
            throw new InvalidArgumentException('Expected an unqualified identifier.');
        }

        return $name;
    }

    public static function quote(string $value, bool $wildcard = false): string
    {
        return implode('.', array_map(static fn ($part) => $part === '*' ? '*' : '`'.$part.'`',
            explode('.', self::column($value, $wildcard))));
    }

    public static function projection(string $value): string
    {
        $parts = preg_split('/\s+(?:as\s+)?/i', trim($value));
        if (count($parts) > 2) {
            throw new InvalidArgumentException('Expected a column and optional alias; use fieldRaw() for SQL.');
        }
        $column = self::quote($parts[0], true);

        return isset($parts[1]) ? $column.' as `'.self::name($parts[1]).'`' : $column;
    }

    public static function boolean(string $boolean): string
    {
        $boolean = strtolower(trim($boolean));
        if (!in_array($boolean, ['and', 'or'], true)) {
            throw new InvalidArgumentException('Expected AND or OR.');
        }

        return $boolean;
    }
}
