<?php

namespace App\Services\System;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/** Authors menu metadata whenever an administrator creates or changes a menu. */
final class AdminNavigationMetadata
{
    public static function forRule(array $rule, mixed $stored = null, ?string $storedUrl = null): string
    {
        $submitted = self::decode($rule['navigation'] ?? null);
        $metadata = array_replace(self::decode($stored), $submitted);
        if (array_key_exists('presentation', $submitted)) {
            unset($metadata['legacy_layout_review']);
        }
        if ($storedUrl !== null && trim((string) ($rule['url'] ?? '')) !== trim($storedUrl)
            && !array_key_exists('inherit', $submitted)) {
            unset($metadata['inherit']);
        }
        $metadata += ['presentation' => 'sidebar', 'target' => 'internal'];
        if (!in_array($metadata['presentation'], ['sidebar', 'dropdown'], true)
            || !in_array($metadata['target'], ['internal', 'external'], true)
            || (isset($metadata['inherit']) && !is_bool($metadata['inherit']))
            || (isset($metadata['audience']) && !in_array($metadata['audience'], ['', 'super_admin'], true))) {
            throw new InvalidArgumentException('Invalid menu navigation metadata.');
        }
        $parts = parse_url(trim((string) ($rule['url'] ?? '')));
        if ($parts === false) {
            throw new InvalidArgumentException('Invalid menu URL.');
        }
        $metadata['target'] = isset($parts['host']) || isset($parts['scheme']) ? 'external' : 'internal';

        return json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function columns(string $name, string $url = '', array $metadata = []): array
    {
        if (!Schema::hasColumn('auth_rule', 'navigation')) {
            return [];
        }
        $stored = DB::table('auth_rule')->where('name', $name)->first(['navigation', 'url']);
        return ['navigation' => self::forRule(['url' => $url, 'navigation' => $metadata],
            $stored?->navigation, $stored === null ? null : (string) $stored->url)];
    }

    private static function decode(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        $decoded = is_string($value) ? json_decode($value, true, 512, JSON_THROW_ON_ERROR) : $value;
        if (!is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            throw new InvalidArgumentException('Menu navigation must be an object.');
        }
        return $decoded;
    }
}
