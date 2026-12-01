<?php

namespace App\Services\Theme;

/** Context encoding for existing inline JS strings and nested HTML attributes.
 * Complete JS expressions should use Illuminate\Support\Js instead.
 */
final class ThemeOutput
{
    public static function attribute(mixed $value): string
    {
        return strtr(e(self::textValue($value)), [
            ' ' => '&#32;', "\t" => '&#9;', "\n" => '&#10;', "\r" => '&#13;', "\f" => '&#12;', '=' => '&#61;', '`' => '&#96;',
        ]);
    }

    private static function textValue(mixed $value): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
    }

    public static function json(mixed $value, int $flags = 0): string
    {
        $safeFlags = ($flags & (JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
            | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
        $json = json_encode($value, $safeFlags);
        return $json === false ? 'null' : $json;
    }

    public static function jsFragment(mixed $value): string
    {
        $encoded = substr(self::json(self::textValue($value)), 1, -1);
        return preg_replace_callback(
            '/\\\\(?:u[0-9a-f]{4}|.)|[^a-z0-9_]/i',
            static fn ($match) => $match[0][0] === '\\' ? $match[0] : sprintf('\\u%04x', ord($match[0])),
            $encoded,
        );
    }

    public static function url(mixed $value, bool $image = false): string
    {
        $url = trim(self::textValue($value));
        if (preg_match('/[\x00-\x20\x7f]/', $url) || str_contains($url, '\\')) {
            return '';
        }
        if ($image && preg_match('~\Adata:image/(?:png|gif|jpeg|webp|x-icon);base64,[a-z0-9+/=]+\z~i', $url)) {
            return $url;
        }
        if (preg_match('/\A[a-z][a-z0-9+.-]*:/i', $url, $scheme)
            && !in_array(strtolower($scheme[0]), ['http:', 'https:', 'mailto:', 'tel:'], true)) {
            return '';
        }
        return $url;
    }

}
