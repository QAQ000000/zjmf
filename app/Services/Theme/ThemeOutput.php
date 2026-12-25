<?php

namespace App\Services\Theme;

use League\CommonMark\CommonMarkConverter;
use League\CommonMark\Extension\Table\TableExtension;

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

    public static function markdown(string $markdown, bool $tables = false): string
    {
        $converter = new CommonMarkConverter([
            'html_input' => 'strip', 'allow_unsafe_links' => false, 'max_nesting_level' => 30,
        ]);
        if ($tables) {
            $converter->getEnvironment()->addExtension(new TableExtension());
        }
        return self::html((string) $converter->convert($markdown));
    }

    public static function html(mixed $value): string
    {
        $value = self::textValue($value);
        if ($value === '') {
            return '';
        }

        static $purifier;
        if ($purifier === null) {
            $config = \HTMLPurifier_Config::createDefault();
            $config->set('Cache.DefinitionImpl', null);
            $config->set('HTML.Allowed', 'p,br,div,span[class],b,strong,i,em,u,s,blockquote,code,pre,ol,ul,li,dl,dt,dd,h1,h2,h3,h4,h5,h6,hr,a[href|title|class],img[src|alt|width|height],table,thead,tbody,tfoot,tr,th[colspan|rowspan],td[colspan|rowspan]');
            $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
            $purifier = new \HTMLPurifier($config);
        }
        return $purifier->purify($value);
    }

    /** Markup rendered by installed payment and certification drivers. */
    public static function installedPluginHtml(mixed $value): string
    {
        return $value instanceof \Illuminate\Contracts\Support\Htmlable
            ? $value->toHtml()
            : (is_string($value) ? $value : '');
    }

    public static function oauthImage(string $source, int $size): string
    {
        $source = self::imageDataUrl($source);
        if ($source === '') {
            return '';
        }

        // An SVG loaded as an image is inert. Inline SVG can execute script.
        return '<img width="'.$size.'" height="'.$size.'" src="'.e($source).'" alt="" />';
    }

    private static function imageDataUrl(string $source): string
    {
        $source = preg_replace('/\s+/', '', $source);

        return preg_match('~\Adata:image/(?:svg\+xml|png|gif|jpeg|webp|x-icon|vnd\.microsoft\.icon);base64,[a-z0-9+/]+={0,2}\z~i', $source)
            ? $source
            : '';
    }

    public static function oauthIcon(mixed $markup): string
    {
        if (!preg_match('/\A<img width="(30|40)" height="\1" src="([^"]+)" alt="" \/>\z/', self::textValue($markup), $image)) {
            return '';
        }

        return self::oauthImage($image[2], (int) $image[1]);
    }

    /** Menu services historically return target/rel as an attribute string. */
    public static function linkAttributes(mixed $value): string
    {
        $attributes = '';
        if (preg_match('/\btarget\s*=\s*[\'\"](_blank|_self|_parent|_top)[\'\"]/i', self::textValue($value), $target)) {
            $attributes = 'target="'.strtolower($target[1]).'"';
            if (strtolower($target[1]) === '_blank') {
                $attributes .= ' rel="noopener noreferrer"';
            }
        }
        return $attributes;
    }

    public static function url(mixed $value, bool $image = false): string
    {
        $url = trim(self::textValue($value), ' ');
        if ($image && preg_match('/\A\s*data:/i', $url)) {
            return self::imageDataUrl($url);
        }
        if (preg_match('/[\x00-\x20\x7f]/', $url) || str_contains($url, '\\')) {
            return '';
        }
        if (preg_match('/\A[a-z][a-z0-9+.-]*:/i', $url, $scheme)
            && !in_array(strtolower($scheme[0]), ['http:', 'https:', 'mailto:', 'tel:'], true)) {
            return '';
        }
        return $url;
    }

}
